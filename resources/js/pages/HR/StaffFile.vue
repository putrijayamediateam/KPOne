<script setup lang="ts">
// HR-4a /hr/records/{worker}: one staff file with Employment, Personal and Bank tabs (Documents and Checklist arrive with
// HR-4b). Sensitive values arrive masked; only Show (audited) releases one. HR-PLAN 11.2, 11.3 and 11.6.
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import HelpfulInfo from '@/components/billing/HelpfulInfo.vue';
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
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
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

// Layout B (owner, 9 Dec 2026): the rail's one-line summary, and each attention reason jumps to its section.
const summaryLine = computed(() => {
    const p =
        props.file.periods.find((x) => !x.endsOn) ?? props.file.periods[0];

    if (!p) {
        return null;
    }

    if (p.endsOn) {
        return `${p.typeLabel}, ended ${dateLabel(p.endsOn)}`;
    }

    if (w.value.probationEndsOn) {
        return `${p.typeLabel} since ${dateLabel(p.startsOn)}, probation ends ${dateLabel(w.value.probationEndsOn)}`;
    }

    return `${p.typeLabel} since ${dateLabel(p.startsOn)}`;
});
const attentionTab = (reason: string) =>
    reason.startsWith('Bank')
        ? 'bank'
        : reason.startsWith('Correction')
          ? personalCorrections.value.length
              ? 'personal'
              : 'bank'
          : 'employment';
const fileHelpAbout =
    "One person's staff file: employment, personal details, bank, documents and the onboarding checklist.";
const fileHelpTips = [
    'A bank change waits until a second person confirms it.',
    'Opening a document is recorded.',
    'Nothing here changes the KPJaya account.',
];

// Side panels, option A (owner, 9 Dec 2026): the Open shifts style, a blue band repeating what is typed, soft groups
// and Cancel with the main button fixed at the bottom.
const SF_BAND =
    'rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
const SF_CHIP = 'rounded-full bg-white/[0.18] px-2 py-px text-xs';
const SF_GROUP = 'flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3';
const SF_FOOT =
    'sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3';
const sfPill = (on: boolean) =>
    on
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';
const labelOf = (
    options: { value: string | number; label: string }[],
    value: string,
) => options.find((o) => String(o.value) === value)?.label ?? '';
// Only the last four digits of an account show in the band.
const lastFour = (v: string) => {
    const clean = v.replace(/\s+/g, '');

    return clean.length > 4 ? `••••${clean.slice(-4)}` : clean;
};
const periodTitle = computed(() => {
    const type = labelOf(props.file.options.types, period.type);

    if (!type) {
        return 'Choose the type';
    }

    return period.startsOn
        ? `${type} · from ${dateLabel(period.startsOn)}`
        : type;
});
const periodChips = computed(() =>
    [
        period.probationEndsOn
            ? `Probation ends ${dateLabel(period.probationEndsOn)}`
            : '',
        period.endsOn ? `Ends ${dateLabel(period.endsOn)}` : '',
        'Ending it changes nothing on the KPJaya account',
    ].filter(Boolean),
);
const positionChips = computed(() =>
    [
        props.file.options.departments.find(
            (d) => String(d.id) === position.departmentId,
        )?.name ?? '',
        position.reportsTo
            ? `Reports to ${props.file.workers.find((x) => String(x.id) === String(position.reportsTo))?.name ?? ''}`
            : '',
        'Directory title not changed',
    ].filter(Boolean),
);
const bankTitle = computed(
    () =>
        [bankForm.bankName.trim(), lastFour(bankForm.account)]
            .filter(Boolean)
            .join(' · ') || 'New bank details',
);
const personalIdentityKinds = [
    { value: '', label: 'Keep what is recorded' },
    { value: 'ic', label: 'IC (MyKad)' },
    { value: 'passport', label: 'Passport' },
];
const personalAddress = [
    { key: 'line1', label: 'Address line 1', span: 'col-span-6' },
    { key: 'line2', label: 'Address line 2 (optional)', span: 'col-span-6' },
    { key: 'postcode', label: 'Postcode', span: 'col-span-2' },
    { key: 'city', label: 'City', span: 'col-span-4' },
    { key: 'state', label: 'State', span: 'col-span-3' },
    { key: 'country', label: 'Country', span: 'col-span-3' },
] as const;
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
        <!-- Layout B (owner, 9 Dec 2026): the staff list, the file and a side rail from 1280 px; file and rail from 1024 px; one column on a phone. -->
        <div class="file-layout w-full gap-4 px-5 pt-4 pb-5">
            <!-- The people with a staff file, as in the demo: beside the file from 1280 px, after it below that. Same people as the Staff files tab. -->
            <aside
                class="file-list-area flex h-fit flex-col gap-2 rounded-[26px] bg-card p-3 shadow-card ring-1 ring-foreground/[0.04]"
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
                    class="relative mb-1 inline-flex max-w-full flex-wrap items-center gap-0.5 self-start rounded-full bg-muted p-1"
                    role="group"
                    aria-label="Show"
                >
                    <SlidingPill />
                    <button
                        v-for="opt in listStatuses"
                        :key="opt.value"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            listStatus === opt.value
                                ? 'font-semibold text-foreground'
                                : ''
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
            <div class="file-head-area flex min-w-0 flex-col gap-3">
                <div class="flex flex-col gap-2">
                    <Link
                        href="/hr/records?tab=files"
                        class="min-h-11 content-center self-start text-sm text-muted-foreground underline-offset-4 hover:underline lg:min-h-0"
                        >← Staff files</Link
                    >
                    <h1 class="text-2xl font-semibold text-balance">
                        {{ w.name }}
                    </h1>
                    <nav
                        class="relative inline-flex max-w-full items-center gap-0.5 self-start overflow-x-auto rounded-full bg-muted p-1 lg:flex-wrap"
                        aria-label="Staff file sections"
                        data-test="file-sections"
                    >
                        <SlidingPill remember="hr-staff-file-tabs" />
                        <button
                            v-for="t in tabs"
                            :key="t.value"
                            type="button"
                            class="inline-flex min-h-11 shrink-0 cursor-pointer items-center justify-center rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                            :class="
                                file.tab === t.value
                                    ? 'font-semibold text-foreground'
                                    : ''
                            "
                            :aria-current="
                                file.tab === t.value ? 'page' : undefined
                            "
                            :data-test="`file-section-${t.value}`"
                            @click="selectTab(t.value)"
                        >
                            {{ t.label }}
                        </button>
                    </nav>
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
            </div>

            <aside
                class="file-rail-area flex min-w-0 flex-col gap-4"
                aria-label="About this person"
                data-test="file-rail"
            >
                <section
                    class="rounded-[26px] bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                    aria-label="Staff file summary"
                    data-test="file-summary"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-12 shrink-0 items-center justify-center rounded-full bg-background/70 text-sm font-semibold"
                            aria-hidden="true"
                            >{{ initials }}</span
                        >
                        <div class="min-w-0">
                            <p class="font-semibold">{{ w.role }}</p>
                            <div
                                class="mt-1 flex flex-wrap items-center gap-1.5"
                            >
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
                                                ? 'Locum doctor with a KPJaya sign-in'
                                                : 'Locum with a KPJaya sign-in'
                                            : 'Locum, no KPJaya sign-in'
                                    "
                                    tone="neutral"
                                />
                            </div>
                        </div>
                    </div>
                    <p
                        v-if="summaryLine"
                        class="mt-3 text-sm text-muted-foreground"
                        data-test="file-summary-line"
                    >
                        {{ summaryLine }}
                    </p>
                </section>

                <section
                    v-if="file.attention.length"
                    class="rounded-[26px] bg-warning/10 p-4 text-sm dark:bg-warning/15"
                    aria-labelledby="attention-title"
                    data-test="attention"
                >
                    <h2 id="attention-title" class="font-semibold">
                        {{
                            file.attention.length === 1
                                ? 'Needs attention'
                                : `${file.attention.length} things need attention`
                        }}
                    </h2>
                    <ul class="mt-2 flex flex-col items-start gap-1.5">
                        <li v-for="reason in file.attention" :key="reason">
                            <button
                                type="button"
                                class="inline-flex min-h-11 cursor-pointer items-center gap-1 rounded-full bg-background/70 px-3 text-[13px] font-medium hover:bg-background focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                                data-test="attention-jump"
                                @click="selectTab(attentionTab(reason))"
                            >
                                {{ reason }} <span aria-hidden="true">→</span>
                            </button>
                        </li>
                    </ul>
                </section>

                <HelpfulInfo :about="fileHelpAbout" :tips="fileHelpTips" />
            </aside>

            <div class="file-body-area flex min-w-0 flex-col gap-4">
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
                        <h2 class="text-base font-semibold">KPJaya sign-in</h2>
                        <template v-if="file.signIn.state === 'none'">
                            <p class="text-sm text-muted-foreground">
                                A locum has no KPJaya sign-in unless HR asks for
                                one. A locum sees only their own shifts, open
                                shifts and their own pay statement. A locum
                                doctor also works as a resident doctor in
                                KPJaya.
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
                        :hero="{
                            label: 'Sign-in request',
                            value: w.name,
                            detail: 'Waiting for the administrator',
                        }"
                        destructive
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
                        Ending a period changes nothing on the KPJaya account.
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
                        class="w-full gap-0 overflow-y-auto sm:max-w-md"
                        data-test="document-sheet"
                    >
                        <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                            <SheetTitle>Add a document</SheetTitle>
                            <SheetDescription class="sr-only"
                                >PDF, JPG or PNG, up to 10 MB. The file is
                                checked and stored encrypted; its name is not
                                kept.</SheetDescription
                            >
                        </SheetHeader>
                        <form
                            id="document-form"
                            class="flex flex-1 flex-col gap-3 px-4 pb-4"
                            @submit.prevent="sendUpload"
                        >
                            <div :class="SF_BAND" data-test="document-band">
                                <p class="text-[12.5px] text-white/85">
                                    Add a document
                                </p>
                                <p class="truncate text-xl font-extrabold">
                                    {{
                                        labelOf(
                                            file.options.documentCategories,
                                            upload.category,
                                        ) || 'Choose the type'
                                    }}
                                </p>
                                <p class="mt-1.5 flex flex-wrap gap-1.5">
                                    <span :class="SF_CHIP"
                                        >PDF, JPG or PNG, up to 10 MB</span
                                    >
                                    <span :class="SF_CHIP"
                                        >Stored encrypted</span
                                    >
                                    <span :class="SF_CHIP"
                                        >File name not kept</span
                                    >
                                </p>
                            </div>
                            <section :class="SF_GROUP">
                                <div class="grid gap-1.5">
                                    <!-- prettier-ignore -->
                                    <Label for="document-category"><span id="document-category-label">Type *</span></Label>
                                    <div
                                        id="document-category"
                                        role="group"
                                        aria-labelledby="document-category-label"
                                        class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:grid-cols-3"
                                    >
                                        <SlidingPill />
                                        <Button
                                            v-for="c in file.options
                                                .documentCategories"
                                            :key="c.value"
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="h-auto min-h-11 rounded-full whitespace-normal sm:min-h-8"
                                            :class="
                                                sfPill(
                                                    upload.category ===
                                                        String(c.value),
                                                )
                                            "
                                            :aria-pressed="
                                                upload.category ===
                                                String(c.value)
                                            "
                                            @click="
                                                upload.category = String(
                                                    c.value,
                                                )
                                            "
                                            >{{ c.label }}</Button
                                        >
                                    </div>
                                    <InputError :message="errors.category" />
                                </div>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div class="grid min-w-0 gap-1.5">
                                        <Label for="document-issued"
                                            >Issue date (optional)</Label
                                        >
                                        <DateField
                                            id="document-issued"
                                            v-model="upload.issuedOn"
                                        />
                                        <InputError
                                            :message="errors.issued_on"
                                        />
                                    </div>
                                    <div class="grid min-w-0 gap-1.5">
                                        <Label for="document-expires"
                                            >Expiry date (optional)</Label
                                        >
                                        <DateField
                                            id="document-expires"
                                            v-model="upload.expiresOn"
                                        />
                                        <InputError
                                            :message="errors.expires_on"
                                        />
                                    </div>
                                </div>
                            </section>
                            <section :class="SF_GROUP">
                                <div class="grid gap-1.5">
                                    <Label for="document-file">File *</Label>
                                    <input
                                        id="document-file"
                                        type="file"
                                        accept="application/pdf,image/jpeg,image/png"
                                        class="peer sr-only"
                                        :aria-invalid="!!errors.file"
                                        @change="onFile"
                                    />
                                    <label
                                        for="document-file"
                                        class="flex min-h-11 cursor-pointer items-center justify-center rounded-[16px] border border-dashed border-muted-foreground/40 px-3 py-3 text-center text-sm font-medium text-primary peer-focus-visible:ring-2 peer-focus-visible:ring-ring"
                                        data-test="document-file-pick"
                                        >{{
                                            upload.file
                                                ? upload.file.name
                                                : '+ Choose a file'
                                        }}</label
                                    >
                                    <InputError :message="errors.file" />
                                </div>
                            </section>
                        </form>
                        <div :class="SF_FOOT" data-test="document-foot">
                            <Button
                                type="button"
                                variant="secondary"
                                class="min-h-11 flex-1"
                                @click="upload.open = false"
                                >Cancel</Button
                            >
                            <Button
                                type="submit"
                                form="document-form"
                                class="min-h-11 flex-[2]"
                                :disabled="upload.processing || !upload.file"
                                data-test="document-save"
                            >
                                {{
                                    upload.processing
                                        ? 'Adding…'
                                        : 'Add document'
                                }}
                            </Button>
                        </div>
                    </SheetContent>
                </Sheet>

                <!-- Remove document dialog -->
                <OperationalConfirmDialog
                    :open="removal.document !== null"
                    title="Remove this document?"
                    description="The file is deleted; the record that it existed stays."
                    :hero="{
                        label: 'Document',
                        value: removal.document?.categoryLabel,
                        detail: w.name,
                    }"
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
                        class="w-full gap-0 overflow-y-auto sm:max-w-md"
                        data-test="period-sheet"
                    >
                        <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                            <SheetTitle>{{
                                period.editing
                                    ? 'Change employment period'
                                    : 'Add employment period'
                            }}</SheetTitle>
                            <SheetDescription class="sr-only"
                                >Ending a period changes nothing on the KPJaya
                                account.</SheetDescription
                            >
                        </SheetHeader>
                        <form
                            id="period-form"
                            class="flex flex-1 flex-col gap-3 px-4 pb-4"
                            @submit.prevent="savePeriod"
                        >
                            <ErrorState
                                v-if="errors.records"
                                :message="errors.records"
                            />
                            <div :class="SF_BAND" data-test="period-band">
                                <p class="text-[12.5px] text-white/85">
                                    Employment period
                                </p>
                                <p class="truncate text-xl font-extrabold">
                                    {{ periodTitle }}
                                </p>
                                <p class="mt-1.5 flex flex-wrap gap-1.5">
                                    <span
                                        v-for="chip in periodChips"
                                        :key="chip"
                                        :class="SF_CHIP"
                                        >{{ chip }}</span
                                    >
                                </p>
                            </div>
                            <section :class="SF_GROUP">
                                <div class="grid gap-1.5">
                                    <Label for="period-type"
                                        ><span id="period-type-label"
                                            >Type</span
                                        ></Label
                                    >
                                    <div
                                        id="period-type"
                                        role="group"
                                        aria-labelledby="period-type-label"
                                        class="relative grid grid-cols-3 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:grid-cols-5 sm:rounded-full"
                                    >
                                        <SlidingPill />
                                        <Button
                                            v-for="t in file.options.types"
                                            :key="t.value"
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="min-h-11 rounded-full px-1 sm:min-h-8"
                                            :class="
                                                sfPill(
                                                    period.type ===
                                                        String(t.value),
                                                )
                                            "
                                            :aria-pressed="
                                                period.type === String(t.value)
                                            "
                                            @click="
                                                period.type = String(t.value)
                                            "
                                            >{{ t.label }}</Button
                                        >
                                    </div>
                                    <InputError :message="errors.type" />
                                </div>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div class="grid min-w-0 gap-1.5">
                                        <Label for="period-start"
                                            >Start date</Label
                                        >
                                        <DateField
                                            id="period-start"
                                            v-model="period.startsOn"
                                            :aria-invalid="!!errors.starts_on"
                                        />
                                        <InputError
                                            :message="errors.starts_on"
                                        />
                                    </div>
                                    <div class="grid min-w-0 gap-1.5">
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
                                    <div class="grid min-w-0 gap-1.5">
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
                                    <div class="grid min-w-0 gap-1.5">
                                        <Label for="period-confirmed"
                                            >Confirmed on (optional)</Label
                                        >
                                        <DateField
                                            id="period-confirmed"
                                            v-model="period.confirmedOn"
                                        />
                                        <InputError
                                            :message="errors.confirmed_on"
                                        />
                                    </div>
                                </div>
                            </section>
                            <section
                                v-for="list in [
                                    {
                                        show: !!period.endsOn,
                                        id: 'period-end-reason',
                                        label: 'Why it ended',
                                        options: file.options.endReasons,
                                        field: 'endReason',
                                        error: errors.end_reason,
                                    },
                                    {
                                        show: needsEditReason,
                                        id: 'period-edit-reason',
                                        label: 'Why this is being changed',
                                        options: file.options.editReasons,
                                        field: 'editReason',
                                        error: errors.edit_reason,
                                    },
                                ] as const"
                                v-show="list.show"
                                :key="list.id"
                                class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                            >
                                <Label :for="list.id">{{ list.label }}</Label>
                                <div
                                    :id="list.id"
                                    role="radiogroup"
                                    :aria-label="list.label"
                                    class="flex flex-col"
                                >
                                    <button
                                        v-for="r in list.options"
                                        :key="r.value"
                                        type="button"
                                        role="radio"
                                        :aria-checked="
                                            period[list.field] ===
                                            String(r.value)
                                        "
                                        class="flex min-h-11 items-center justify-between gap-3 border-b border-border/60 text-left text-sm last:border-b-0 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        @click="
                                            period[list.field] = String(r.value)
                                        "
                                    >
                                        {{ r.label }}
                                        <span
                                            class="size-[18px] shrink-0 rounded-full border-2"
                                            :class="
                                                period[list.field] ===
                                                String(r.value)
                                                    ? 'border-[5px] border-primary'
                                                    : 'border-muted-foreground/40'
                                            "
                                            aria-hidden="true"
                                        ></span>
                                    </button>
                                </div>
                                <InputError :message="list.error" />
                            </section>
                            <section
                                class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                            >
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
                            </section>
                        </form>
                        <div :class="SF_FOOT" data-test="period-foot">
                            <Button
                                type="button"
                                variant="secondary"
                                class="min-h-11 flex-1"
                                @click="period.open = false"
                                >Cancel</Button
                            >
                            <Button
                                type="submit"
                                form="period-form"
                                class="min-h-11 flex-[2]"
                                :disabled="period.processing"
                                data-test="period-save"
                            >
                                {{ period.processing ? 'Saving…' : 'Save' }}
                            </Button>
                        </div>
                    </SheetContent>
                </Sheet>

                <!-- Position sheet -->
                <Sheet v-model:open="position.open">
                    <SheetContent
                        class="w-full gap-0 overflow-y-auto sm:max-w-md"
                        data-test="position-sheet"
                    >
                        <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                            <SheetTitle>Add position</SheetTitle>
                            <SheetDescription class="sr-only"
                                >The directory job title in Staff and access is
                                not changed.</SheetDescription
                            >
                        </SheetHeader>
                        <form
                            id="position-form"
                            class="flex flex-1 flex-col gap-3 px-4 pb-4"
                            @submit.prevent="savePosition"
                        >
                            <div :class="SF_BAND" data-test="position-band">
                                <p class="text-[12.5px] text-white/85">
                                    Add position
                                </p>
                                <p class="truncate text-xl font-extrabold">
                                    {{
                                        position.title.trim() || 'New position'
                                    }}
                                </p>
                                <p class="mt-1.5 flex flex-wrap gap-1.5">
                                    <span
                                        v-for="chip in positionChips"
                                        :key="chip"
                                        :class="SF_CHIP"
                                        >{{ chip }}</span
                                    >
                                </p>
                            </div>
                            <section :class="SF_GROUP">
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
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div class="grid min-w-0 gap-1.5">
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
                                        <InputError
                                            :message="errors.department_id"
                                        />
                                    </div>
                                    <div class="grid min-w-0 gap-1.5">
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
                                        <InputError
                                            :message="errors.reports_to"
                                        />
                                    </div>
                                </div>
                                <div class="grid gap-1.5">
                                    <Label for="position-from"
                                        >Applies from</Label
                                    >
                                    <DateField
                                        id="position-from"
                                        v-model="position.fromDate"
                                        :aria-invalid="!!errors.from_date"
                                    />
                                    <InputError :message="errors.from_date" />
                                </div>
                            </section>
                        </form>
                        <div :class="SF_FOOT" data-test="position-foot">
                            <Button
                                type="button"
                                variant="secondary"
                                class="min-h-11 flex-1"
                                @click="position.open = false"
                                >Cancel</Button
                            >
                            <Button
                                type="submit"
                                form="position-form"
                                class="min-h-11 flex-[2]"
                                :disabled="position.processing"
                            >
                                {{
                                    position.processing
                                        ? 'Saving…'
                                        : 'Add position'
                                }}
                            </Button>
                        </div>
                    </SheetContent>
                </Sheet>

                <!-- Personal sheet -->
                <Sheet v-model:open="personal.open">
                    <SheetContent
                        class="w-full gap-0 overflow-y-auto sm:max-w-md"
                        data-test="personal-sheet"
                    >
                        <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                            <SheetTitle>Edit personal details</SheetTitle>
                            <SheetDescription class="sr-only"
                                >Hidden values are not filled in. Leave a field
                                empty to keep what is
                                recorded.</SheetDescription
                            >
                        </SheetHeader>
                        <form
                            id="personal-form"
                            class="flex flex-1 flex-col gap-3 px-4 pb-4"
                            @submit.prevent="savePersonal"
                        >
                            <ErrorState
                                v-if="errors.records"
                                :message="errors.records"
                            />
                            <div :class="SF_BAND" data-test="personal-band">
                                <p class="text-[12.5px] text-white/85">
                                    Edit personal details
                                </p>
                                <p class="truncate text-xl font-extrabold">
                                    {{ personal.legalName.trim() || w.name }}
                                </p>
                                <p class="mt-1.5 flex flex-wrap gap-1.5">
                                    <span :class="SF_CHIP"
                                        >Hidden values are not filled in</span
                                    >
                                    <span :class="SF_CHIP"
                                        >Leave empty to keep what is
                                        recorded</span
                                    >
                                </p>
                            </div>
                            <section :class="SF_GROUP">
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div class="grid min-w-0 gap-1.5">
                                        <Label for="personal-legal"
                                            >Legal name</Label
                                        >
                                        <Input
                                            id="personal-legal"
                                            v-model="personal.legalName"
                                            class="max-lg:h-11"
                                            autocomplete="off"
                                        />
                                        <InputError
                                            :message="errors.legal_name"
                                        />
                                    </div>
                                    <div class="grid min-w-0 gap-1.5">
                                        <Label for="personal-preferred"
                                            >Preferred name</Label
                                        >
                                        <Input
                                            id="personal-preferred"
                                            v-model="personal.preferredName"
                                            class="max-lg:h-11"
                                        />
                                        <InputError
                                            :message="errors.preferred_name"
                                        />
                                    </div>
                                </div>
                                <div class="grid gap-1.5">
                                    <Label for="personal-identity-kind"
                                        ><span id="personal-identity-kind-label"
                                            >Identity document</span
                                        ></Label
                                    >
                                    <div
                                        id="personal-identity-kind"
                                        role="group"
                                        aria-labelledby="personal-identity-kind-label"
                                        class="relative grid grid-cols-3 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:rounded-full"
                                    >
                                        <SlidingPill />
                                        <Button
                                            v-for="k in personalIdentityKinds"
                                            :key="k.value"
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="h-auto min-h-11 rounded-full whitespace-normal sm:min-h-8"
                                            :class="
                                                sfPill(
                                                    personal.identityKind ===
                                                        k.value,
                                                )
                                            "
                                            :aria-pressed="
                                                personal.identityKind ===
                                                k.value
                                            "
                                            @click="
                                                personal.identityKind = k.value
                                            "
                                            >{{ k.label }}</Button
                                        >
                                    </div>
                                    <InputError
                                        :message="errors.identity_kind"
                                    />
                                </div>
                                <div
                                    v-if="personal.identityKind"
                                    class="grid items-end gap-3"
                                    :class="
                                        personal.identityKind === 'passport' &&
                                        'grid-cols-[minmax(0,1fr)_7rem]'
                                    "
                                >
                                    <div class="grid min-w-0 gap-1.5">
                                        <Label for="personal-identity-number">{{
                                            personal.identityKind === 'ic'
                                                ? 'IC number'
                                                : 'Passport number'
                                        }}</Label>
                                        <Input
                                            id="personal-identity-number"
                                            v-model="personal.identityNumber"
                                            class="max-lg:h-11"
                                            autocomplete="off"
                                            :aria-invalid="
                                                !!errors.identity_number
                                            "
                                        />
                                        <InputError
                                            :message="errors.identity_number"
                                        />
                                    </div>
                                    <div
                                        v-if="
                                            personal.identityKind === 'passport'
                                        "
                                        class="grid min-w-0 gap-1.5"
                                    >
                                        <Label for="personal-passport-country"
                                            >Issuing country (2-letter
                                            code)</Label
                                        >
                                        <Input
                                            id="personal-passport-country"
                                            v-model="personal.passportCountry"
                                            maxlength="2"
                                            class="uppercase max-lg:h-11"
                                        />
                                        <InputError
                                            :message="errors.passport_country"
                                        />
                                    </div>
                                </div>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div class="grid min-w-0 gap-1.5">
                                        <Label for="personal-dob"
                                            >Date of birth</Label
                                        >
                                        <DateField
                                            id="personal-dob"
                                            v-model="personal.dateOfBirth"
                                        />
                                        <InputError
                                            :message="errors.date_of_birth"
                                        />
                                    </div>
                                    <div class="grid min-w-0 gap-1.5">
                                        <Label for="personal-nationality"
                                            >Nationality</Label
                                        >
                                        <Input
                                            id="personal-nationality"
                                            v-model="personal.nationality"
                                            class="max-lg:h-11"
                                        />
                                        <InputError
                                            :message="errors.nationality"
                                        />
                                    </div>
                                </div>
                                <div class="grid gap-1.5">
                                    <Label for="personal-phone"
                                        >Personal phone</Label
                                    >
                                    <Input
                                        id="personal-phone"
                                        v-model="personal.personalPhone"
                                        class="max-lg:h-11"
                                        type="tel"
                                    />
                                    <InputError
                                        :message="errors.personal_phone"
                                    />
                                </div>
                            </section>
                            <fieldset :class="SF_GROUP">
                                <legend class="sr-only">Address</legend>
                                <p
                                    class="text-xs text-muted-foreground"
                                    aria-hidden="true"
                                >
                                    Address
                                </p>
                                <div class="grid grid-cols-6 gap-3">
                                    <div
                                        v-for="part in personalAddress"
                                        :key="part.key"
                                        class="grid min-w-0 content-start gap-1.5"
                                        :class="part.span"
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
                                            :message="
                                                errors[`address.${part.key}`]
                                            "
                                        />
                                    </div>
                                </div>
                            </fieldset>
                            <fieldset :class="SF_GROUP">
                                <legend class="sr-only">
                                    Emergency contact
                                </legend>
                                <p
                                    class="text-xs text-muted-foreground"
                                    aria-hidden="true"
                                >
                                    Emergency contact
                                </p>
                                <div class="grid grid-cols-2 gap-3">
                                    <div class="grid min-w-0 gap-1.5">
                                        <Label for="personal-em-name"
                                            >Name</Label
                                        >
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
                                    <div class="grid min-w-0 gap-1.5">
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
                                </div>
                                <div class="grid gap-1.5">
                                    <Label for="personal-em-phone">Phone</Label>
                                    <Input
                                        id="personal-em-phone"
                                        v-model="personal.emPhone"
                                        class="max-lg:h-11"
                                        type="tel"
                                    />
                                    <InputError
                                        :message="
                                            errors['emergency_contact.phone']
                                        "
                                    />
                                </div>
                            </fieldset>
                        </form>
                        <div :class="SF_FOOT" data-test="personal-foot">
                            <Button
                                type="button"
                                variant="secondary"
                                class="min-h-11 flex-1"
                                @click="personal.open = false"
                                >Cancel</Button
                            >
                            <Button
                                type="submit"
                                form="personal-form"
                                class="min-h-11 flex-[2]"
                                :disabled="personal.processing"
                                data-test="personal-save"
                            >
                                {{ personal.processing ? 'Saving…' : 'Save' }}
                            </Button>
                        </div>
                    </SheetContent>
                </Sheet>

                <!-- Bank sheet -->
                <Sheet v-model:open="bankForm.open">
                    <SheetContent
                        class="w-full gap-0 overflow-y-auto sm:max-w-md"
                        data-test="bank-sheet"
                    >
                        <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                            <SheetTitle>{{
                                file.bank.confirmed
                                    ? 'Change bank details'
                                    : 'Enter bank details'
                            }}</SheetTitle>
                            <SheetDescription class="sr-only"
                                >Saved as waiting. Someone other than you and
                                the staff member confirms it.</SheetDescription
                            >
                        </SheetHeader>
                        <form
                            id="bank-form"
                            class="flex flex-1 flex-col gap-3 px-4 pb-4"
                            @submit.prevent="saveBank"
                        >
                            <ErrorState
                                v-if="errors.bank || errors.records"
                                :message="errors.bank ?? errors.records ?? ''"
                            />
                            <div :class="SF_BAND" data-test="bank-band">
                                <p class="text-[12.5px] text-white/85">
                                    Bank details
                                </p>
                                <p class="truncate text-xl font-extrabold">
                                    {{ bankTitle }}
                                </p>
                                <p class="mt-1.5 flex flex-wrap gap-1.5">
                                    <span :class="SF_CHIP"
                                        >Saved as waiting</span
                                    >
                                    <span :class="SF_CHIP"
                                        >Someone else confirms it</span
                                    >
                                </p>
                            </div>
                            <section :class="SF_GROUP">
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
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div class="grid min-w-0 gap-1.5">
                                        <Label for="bank-holder"
                                            >Account holder</Label
                                        >
                                        <Input
                                            id="bank-holder"
                                            v-model="bankForm.holder"
                                            class="max-lg:h-11"
                                            :aria-invalid="!!errors.holder"
                                        />
                                        <InputError :message="errors.holder" />
                                    </div>
                                    <div class="grid min-w-0 gap-1.5">
                                        <Label for="bank-account"
                                            >Account number</Label
                                        >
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
                                </div>
                            </section>
                        </form>
                        <div :class="SF_FOOT" data-test="bank-foot">
                            <Button
                                type="button"
                                variant="secondary"
                                class="min-h-11 flex-1"
                                @click="bankForm.open = false"
                                >Cancel</Button
                            >
                            <Button
                                type="submit"
                                form="bank-form"
                                class="min-h-11 flex-[2]"
                                :disabled="bankForm.processing"
                                data-test="bank-save"
                            >
                                {{
                                    bankForm.processing
                                        ? 'Saving…'
                                        : 'Save for confirmation'
                                }}
                            </Button>
                        </div>
                    </SheetContent>
                </Sheet>

                <!-- Bank decision dialog -->
                <OperationalConfirmDialog
                    :open="bankDecision.open"
                    :title="bankDialog.title"
                    :description="bankDialog.description"
                    :hero="{
                        label: 'New bank account',
                        value: bankDialog.value,
                        detail: bankDialog.recorded,
                    }"
                    :destructive="bankDecision.decision !== 'confirm'"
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
                        correctionDecision.decision === 'apply'
                            ? 'The new value replaces the recorded one.'
                            : 'The recorded value stays.'
                    "
                    :hero="{
                        label: correctionDecision.correction
                            ? `New ${correctionDecision.correction.kindLabel.toLowerCase()}`
                            : 'New value',
                        value: correctionDecision.correction?.new,
                        detail: `Recorded: ${correctionDecision.correction?.recorded ?? ''}`,
                    }"
                    :destructive="correctionDecision.decision === 'reject'"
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

<style scoped>
.file-layout {
    display: grid;
    align-items: start;
    grid-template-columns: minmax(0, 1fr);
    grid-template-areas: 'head' 'rail' 'body' 'list';
}
.file-list-area {
    grid-area: list;
}
.file-head-area {
    grid-area: head;
}
.file-rail-area {
    grid-area: rail;
}
.file-body-area {
    grid-area: body;
}
@media (min-width: 1024px) {
    .file-layout {
        grid-template-columns: minmax(0, 1fr) 16rem;
        grid-template-rows: auto 1fr auto;
        grid-template-areas: 'head rail' 'body rail' 'list list';
    }
}
@media (min-width: 1280px) {
    .file-layout {
        grid-template-columns: 19.5rem minmax(0, 1fr) 16rem;
        grid-template-rows: auto 1fr;
        grid-template-areas: 'list head rail' 'list body rail';
    }
}
</style>
