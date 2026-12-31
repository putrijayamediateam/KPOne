<script setup lang="ts">
// HR-4a /hr/records/{worker}: one person's staff file, everything about them behind tabs (owner, HR prototype idea 21).
// Sensitive values arrive masked; only Show (audited) releases one. HR-PLAN 11.2, 11.3 and 11.6.
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import ChecklistTab from '@/components/hr/records/ChecklistTab.vue';
import DocumentList from '@/components/hr/records/DocumentList.vue';
import MaskedValue from '@/components/hr/records/MaskedValue.vue';
import OutsideExportCard from '@/components/hr/records/OutsideExportCard.vue';
import StaffFileMore from '@/components/hr/records/StaffFileMore.vue';
import StaffFilesFrame from '@/components/hr/records/StaffFilesFrame.vue';
import { dateLabel } from '@/components/hr/records/types';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { ErrorState } from '@/components/ui/state';
import { Textarea } from '@/components/ui/textarea';

import { useStaffFilePage } from '@/composables/hr/useStaffFilePage';
import type {
    Period,
    StaffFilePageProps,
} from '@/composables/hr/useStaffFilePage';
import {
    dots,
    HR_CARD,
    HR_CHIP,
    HR_H2,
    HR_LINK,
    HR_NOTE,
    HR_ROW,
} from '@/lib/hr-ui';

const props = defineProps<StaffFilePageProps>();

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
    probation,
    openProbation,
    saveProbation,
    renewal,
    openRenewal,
    saveRenewal,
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

const who = computed(() =>
    dots(
        w.value.role,
        props.files.rows.find((r) => r.id === w.value.id)?.branch,
        w.value.typeLabel !== w.value.role && w.value.typeLabel,
    ),
);
const running = (p: Period) =>
    !!p.endsOn && p.endsOn >= new Date().toLocaleDateString('en-CA');
const periodLine = (p: Period) =>
    dots(
        `From ${dateLabel(p.startsOn)}${p.endsOn ? ` to ${dateLabel(p.endsOn)}` : ''}`,
        p.probationEndsOn && `probation to ${dateLabel(p.probationEndsOn)}`,
        p.confirmedOn && `confirmed ${dateLabel(p.confirmedOn)}`,
        // A contract that is still running has not ended yet.
        p.endReasonLabel &&
            !(p.endReason === 'contract_ended' && running(p)) &&
            `${running(p) ? 'leaving' : 'ended'}: ${p.endReasonLabel}${p.hasNote ? ' (note kept)' : ''}`,
    );
const inDays = (days: number) =>
    days === 0 ? 'today' : days === 1 ? 'tomorrow' : `in ${days} days`;
const signInLine = computed(() => {
    const s = props.file.signIn;

    if (!s || s.state === 'none') {
        return 'No sign-in. The account administrator creates one when HR asks.';
    }

    return s.state === 'open'
        ? `${s.label}. Asked on ${s.at} for ${s.email}, as ${s.roleLabel ?? 'Locum'}.`
        : `${s.label} as ${s.accountName} (${s.roleLabel ?? 'Locum'}), linked on ${s.at}.`;
});
const FEW = 5;
const allChanges = ref(false);
const shownChanges = computed(() =>
    allChanges.value ? props.file.changes : props.file.changes.slice(0, FEW),
);
/** One line per detail; `show` is the audited field a hidden value is asked by. */
const details = computed(
    (): {
        label: string;
        value?: string | null;
        show?: string;
        mask?: string;
        last4?: string;
    }[] => {
        const p = props.file.personal;
        const hidden = (label: string, has: boolean, show: string) =>
            has ? { label, show } : { label };

        return w.value.kind === 'locum'
            ? [hidden('Contact phone', w.value.hasLocumPhone, 'locum_phone')]
            : [
                  hidden('Legal name', p.legalName, 'legal_name'),
                  { label: 'Preferred name', value: p.preferredName },
                  p.identity
                      ? {
                            label: 'Identity number',
                            show: 'identity',
                            mask: p.identity.mask,
                            last4: p.identity.last4,
                        }
                      : { label: 'Identity number' },
                  hidden('Date of birth', p.dateOfBirth, 'date_of_birth'),
                  { label: 'Nationality', value: p.nationality },
                  hidden('Income tax number', p.taxNumber, 'tax_number'),
                  hidden('EPF number', p.epfNumber, 'epf_number'),
                  hidden('SOCSO number', p.socsoNumber, 'socso_number'),
                  hidden('Address', p.address, 'address'),
                  hidden('Personal phone', p.personalPhone, 'personal_phone'),
                  hidden(
                      'Emergency contact',
                      p.emergencyContact,
                      'emergency_contact',
                  ),
              ];
    },
);
const attentionTab = (reason: string) =>
    reason.startsWith('Bank')
        ? 'bank'
        : reason.startsWith('Correction')
          ? personalCorrections.value.length
              ? 'personal'
              : 'bank'
          : 'employment';
const PAD = 'flex min-w-0 flex-col gap-3 p-[18px]';
const HEAD =
    'flex flex-wrap items-start justify-between gap-x-4 gap-y-2 sm:flex-nowrap';
const SUB = 'text-[13px] text-muted-foreground';
const ROW =
    'flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 py-2.5 first:pt-0 last:pb-0';
const WHITE =
    'h-11 rounded-full border-white bg-white px-5 text-[14px] font-semibold text-[#0a4fb4] hover:bg-white/90 hover:text-[#0a4fb4]';
const CLEAR =
    'h-11 rounded-full border border-white/45 bg-white/10 px-5 text-[14px] font-semibold text-white hover:bg-white/20 hover:text-white';
const JUMP =
    'inline-flex min-h-11 cursor-pointer items-center gap-1 rounded-full bg-white/15 px-3.5 text-left text-[13px] font-medium hover:bg-white/25 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none disabled:cursor-default disabled:hover:bg-white/15 lg:min-h-8';
const TILE = {
    plain: '',
    green: 'text-success',
    amber: 'text-warning',
    red: 'text-destructive',
};
const STATUTORY = [
    { key: 'taxNumber', field: 'tax_number', label: 'Income tax number' },
    { key: 'epfNumber', field: 'epf_number', label: 'EPF number' },
    { key: 'socsoNumber', field: 'socso_number', label: 'SOCSO number' },
] as const;
const SIGN_IN_ROLES = [
    {
        value: 'locum',
        label: 'Locum',
        note: 'Own shifts, open shifts and own pay statement only. No patient details.',
        test: 'sign-in-role-locum',
    },
    {
        value: 'locum_doctor',
        label: 'Locum doctor',
        note: 'Also works as a resident doctor: consultations, MC, referral and attendance letters. Only the Director gives that role.',
        test: 'sign-in-role-locum-doctor',
    },
];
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
    <StaffFilesFrame
        :files="files"
        :options="file.options"
        :can-manage="canManage"
        :current="w.id"
        :index="index"
    >
        <Link
            href="/hr/records?tab=files"
            class="inline-flex min-h-11 items-center self-start text-sm font-semibold text-primary lg:hidden"
            >← Staff files</Link
        >
        <!-- The person: who, how things stand today, and what needs doing -->
        <section
            class="rounded-[24px] bg-[linear-gradient(135deg,#072a66,#0b4fb8_60%,#1b72ec)] px-5 py-5 text-white sm:px-6"
            aria-labelledby="file-name"
            data-test="file-summary"
        >
            <div
                class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3"
            >
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h2
                            id="file-name"
                            class="text-[25px] leading-tight font-bold tracking-tight break-words"
                        >
                            {{ w.name }}
                        </h2>
                        <span
                            class="rounded-full bg-white/20 px-2.5 py-0.5 text-[12.5px] font-semibold"
                            >{{ w.statusLabel }}</span
                        >
                    </div>
                    <p class="mt-0.5 text-[13px] text-white/80">{{ who }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        v-if="file.moreTabs.includes('letters')"
                        as-child
                        :class="CLEAR"
                        ><Link :href="`/hr/letters?worker=${w.id}`"
                            >Write a letter</Link
                        ></Button
                    >
                    <Button
                        v-if="file.moreTabs.includes('pay') && !file.payOutside"
                        as-child
                        :class="WHITE"
                        ><Link :href="`/hr/payroll?tab=profiles&person=${w.id}`"
                            >Open pay</Link
                        ></Button
                    >
                </div>
            </div>
            <dl
                v-if="file.tiles.length"
                class="mt-4 grid grid-cols-2 gap-2"
                :class="
                    file.tiles.length === 4
                        ? 'xl:grid-cols-4'
                        : 'xl:grid-cols-3'
                "
                data-test="file-tiles"
            >
                <div
                    v-for="t in file.tiles"
                    :key="t.label"
                    class="min-w-0 rounded-[14px] bg-card px-3.5 py-2.5 text-foreground"
                >
                    <dt class="text-[12.5px] text-muted-foreground">
                        {{ t.label }}
                    </dt>
                    <dd class="font-semibold break-words" :class="TILE[t.tone]">
                        {{ t.value }}
                    </dd>
                </div>
            </dl>
            <div
                v-if="file.attention.length || file.workPermits.length"
                class="mt-4 flex flex-wrap items-center gap-2"
                data-test="attention"
            >
                <h3 class="text-[13px] font-semibold">Needs attention</h3>
                <button
                    v-for="reason in file.attention"
                    :key="reason"
                    type="button"
                    :class="JUMP"
                    data-test="attention-jump"
                    @click="selectTab(attentionTab(reason))"
                >
                    {{ reason }} <span aria-hidden="true">→</span>
                </button>
                <button
                    v-for="line in file.workPermits"
                    :key="line"
                    type="button"
                    :class="JUMP"
                    data-test="work-permit"
                    :disabled="!file.moreTabs.includes('credentials')"
                    @click="selectTab('credentials')"
                >
                    {{ line }}
                </button>
            </div>
        </section>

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
                    file.tab === t.value ? 'font-semibold text-foreground' : ''
                "
                :aria-current="file.tab === t.value ? 'page' : undefined"
                :data-test="`file-section-${t.value}`"
                @click="selectTab(t.value)"
            >
                {{ t.label }}
            </button>
        </nav>
        <p
            v-if="file.manageRefusal"
            :class="HR_NOTE"
            data-test="manage-refusal"
        >
            {{ file.manageRefusal }}
        </p>
        <p v-if="file.isSelf" :class="HR_NOTE" data-test="self-note">
            This is your own file. Someone else manages it; use My HR details
            for your contact details and corrections.
        </p>
        <ErrorState
            v-if="
                (errors.records || errors.bank || errors.correction) &&
                !period.open &&
                !renewal.open &&
                !probation.open &&
                !position.open &&
                !personal.open &&
                !bankForm.open &&
                !signIn.open &&
                !bankDecision.open &&
                !correctionDecision.correction
            "
            :message="errors.records ?? errors.bank ?? errors.correction ?? ''"
        />

        <!-- Employment -->
        <template v-if="file.tab === 'employment'">
            <section
                v-if="file.signIn"
                :class="[HR_CARD, PAD]"
                aria-labelledby="sign-in-title"
                data-test="locum-sign-in"
            >
                <div :class="HEAD">
                    <div class="min-w-0">
                        <h2 id="sign-in-title" :class="HR_H2">
                            KPJaya sign-in
                        </h2>
                        <p :class="SUB">{{ signInLine }}</p>
                    </div>
                    <Button
                        v-if="file.signIn.state === 'none' && file.canManage"
                        data-test="open-sign-in"
                        @click="signIn.open = true"
                        >Ask for a sign-in</Button
                    >
                    <Button
                        v-else-if="
                            file.signIn.state === 'open' && file.canManage
                        "
                        variant="outline"
                        data-test="cancel-sign-in"
                        @click="signIn.cancelOpen = true"
                        >Cancel request</Button
                    >
                </div>
            </section>
            <section
                v-if="file.probation"
                :class="[HR_CARD, PAD]"
                aria-labelledby="probation-title"
                data-test="probation"
            >
                <div :class="[HEAD, 'items-center']">
                    <div class="min-w-0">
                        <h2 id="probation-title" :class="HR_H2">Probation</h2>
                        <p :class="SUB">
                            {{ file.probation.daysLeft < 0 ? 'Ended' : 'Ends' }}
                            {{ dateLabel(file.probation.endsOn) }},
                            <span
                                :class="
                                    file.probation.soon &&
                                    'font-semibold text-warning'
                                "
                                >{{
                                    file.probation.daysLeft < 0
                                        ? 'not confirmed'
                                        : inDays(file.probation.daysLeft)
                                }}</span
                            >
                        </p>
                    </div>
                    <Button
                        v-if="file.canManage"
                        data-test="confirm-open"
                        @click="openProbation"
                        >Confirm staff</Button
                    >
                </div>
            </section>
            <section
                v-if="file.contractEnding"
                :class="[HR_CARD, PAD]"
                aria-labelledby="contract-ending-title"
                data-test="contract-ending"
            >
                <div :class="[HEAD, 'items-center']">
                    <div class="min-w-0">
                        <h2 id="contract-ending-title" :class="HR_H2">
                            Contract ending
                        </h2>
                        <p :class="SUB">
                            {{ dateLabel(file.contractEnding.endsOn) }},
                            <span class="font-semibold text-warning">{{
                                inDays(file.contractEnding.daysLeft)
                            }}</span>
                        </p>
                    </div>
                    <Button
                        v-if="file.canManage"
                        data-test="renew-open"
                        @click="openRenewal"
                        >Renew contract</Button
                    >
                </div>
            </section>
            <section :class="[HR_CARD, PAD]" aria-labelledby="employment-title">
                <div :class="HEAD">
                    <div class="min-w-0">
                        <h2 id="employment-title" :class="HR_H2">
                            Employment periods
                        </h2>
                        <p :class="SUB">
                            Ending a period changes nothing on the KPJaya
                            account. Ask the account administrator to deactivate
                            it.
                        </p>
                    </div>
                    <Button
                        v-if="file.canManage"
                        :variant="
                            file.contractEnding || file.probation
                                ? 'outline'
                                : 'default'
                        "
                        data-test="add-period"
                        @click="openPeriod(null)"
                        >Add employment period</Button
                    >
                </div>
                <p v-if="!file.periods.length" :class="SUB">
                    No employment period yet. Add the first one with its start
                    date and type.
                </p>
                <ul v-else class="divide-y divide-border/60">
                    <li
                        v-for="p in file.periods"
                        :key="p.id"
                        :class="ROW"
                        data-test="period"
                    >
                        <span class="min-w-0">
                            <span class="block font-semibold">{{
                                p.typeLabel
                            }}</span>
                            <span
                                class="block text-[13px] text-muted-foreground"
                                >{{ periodLine(p) }}</span
                            >
                        </span>
                        <Button
                            v-if="file.canManage"
                            variant="outline"
                            :class="HR_ROW"
                            @click="openPeriod(p)"
                            >{{ p.endsOn ? 'Change' : 'Change or end' }}</Button
                        >
                    </li>
                </ul>
            </section>
            <section
                :class="[HR_CARD, PAD]"
                aria-labelledby="position-title-heading"
            >
                <div :class="HEAD">
                    <h2 id="position-title-heading" :class="HR_H2">
                        Position history
                    </h2>
                    <Button
                        v-if="file.canManage"
                        data-test="add-position"
                        @click="openPosition"
                        >Add position</Button
                    >
                </div>
                <p v-if="!file.positions.length" :class="SUB">
                    No position recorded.
                </p>
                <ul v-else class="divide-y divide-border/60">
                    <li
                        v-for="(pos, i) in file.positions"
                        :key="i"
                        :class="ROW"
                    >
                        <span class="min-w-0"
                            ><span class="block font-semibold">{{
                                pos.title
                            }}</span>
                            <span
                                class="block text-[13px] text-muted-foreground"
                                >{{
                                    dots(
                                        `From ${dateLabel(pos.fromDate)}`,
                                        pos.department,
                                        pos.reportsTo &&
                                            `reports to ${pos.reportsTo}`,
                                    )
                                }}</span
                            ></span
                        >
                    </li>
                </ul>
            </section>
            <section
                :class="[HR_CARD, PAD]"
                aria-labelledby="changes-title"
                data-test="recent-changes"
            >
                <div>
                    <h2 id="changes-title" :class="HR_H2">Recent changes</h2>
                    <p :class="SUB">
                        Field names only. Values are never kept in the change
                        list.
                    </p>
                </div>
                <p v-if="!file.changes.length" :class="SUB">No changes yet.</p>
                <ul v-else class="divide-y divide-border/60 text-[13px]">
                    <li
                        v-for="(c, i) in shownChanges"
                        :key="i"
                        class="py-2 first:pt-0 last:pb-0"
                    >
                        {{ timeLabel(c.at) }} · {{ c.by }} · {{ c.area }}:
                        {{ fieldWords(c.fields) }}
                    </li>
                </ul>
                <button
                    v-if="file.changes.length > FEW"
                    type="button"
                    class="self-start"
                    :class="HR_LINK.blue"
                    @click="allChanges = !allChanges"
                >
                    {{
                        allChanges
                            ? 'Show fewer'
                            : `Show all ${file.changes.length}`
                    }}
                </button>
            </section>
        </template>

        <!-- Personal -->
        <template v-if="file.tab === 'personal'">
            <section :class="[HR_CARD, PAD]" aria-labelledby="personal-title">
                <div :class="HEAD">
                    <h2 id="personal-title" :class="HR_H2">Personal details</h2>
                    <Button
                        v-if="file.canManage && w.kind === 'staff'"
                        data-test="edit-personal"
                        @click="openPersonal"
                        >Edit</Button
                    >
                </div>
                <dl class="divide-y divide-border/60">
                    <div
                        v-for="d in details"
                        :key="d.label"
                        class="grid gap-x-4 gap-y-0.5 py-2.5 first:pt-0 last:pb-0 sm:grid-cols-[12rem_minmax(0,1fr)] sm:items-center"
                    >
                        <dt class="text-[13px] text-muted-foreground">
                            {{ d.label }}
                        </dt>
                        <dd class="min-w-0 break-words">
                            <MaskedValue
                                v-if="d.show"
                                :label="d.label"
                                :field="d.label.toLowerCase()"
                                :mask="d.mask ?? 'Hidden'"
                                :last4="d.last4"
                                :worker-id="w.id"
                                :show-field="d.show"
                                :reset-key="file.tab"
                            />
                            <template v-else>{{
                                d.value ?? notGiven
                            }}</template>
                        </dd>
                    </div>
                </dl>
            </section>
            <section
                v-if="personalCorrections.length"
                :class="[HR_CARD, PAD]"
                aria-label="Corrections waiting"
            >
                <h2 :class="HR_H2">Corrections waiting</h2>

                <ul class="divide-y divide-border/60">
                    <li
                        v-for="c in personalCorrections"
                        :key="c.id"
                        :class="ROW"
                        data-test="correction"
                    >
                        <span
                            class="flex min-w-0 flex-1 basis-64 flex-col gap-1"
                        >
                            <span class="font-semibold"
                                >{{ c.kindLabel }}: {{ c.new }}</span
                            >
                            <span class="text-[12.5px] text-muted-foreground">{{
                                dots(
                                    `Recorded: ${c.recorded}`,
                                    c.reasonLabel,
                                    c.hasNote && 'note given',
                                    `asked by ${c.askedBy}`,
                                )
                            }}</span>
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
                        </span>
                        <span
                            v-if="file.canManage"
                            class="flex items-center gap-4"
                        >
                            <button
                                type="button"
                                :class="HR_LINK.red"
                                @click="startCorrectionDecision(c, 'reject')"
                            >
                                Reject
                            </button>
                            <Button
                                variant="outline"
                                :class="HR_ROW"
                                @click="startCorrectionDecision(c, 'apply')"
                                >Apply</Button
                            >
                        </span>
                    </li>
                </ul>
            </section>
        </template>

        <!-- Bank -->
        <template v-if="file.tab === 'bank'">
            <section
                v-if="file.bank.waiting"
                :class="[HR_CARD, PAD]"
                aria-labelledby="bank-waiting-title"
                data-test="bank-waiting"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <h2 id="bank-waiting-title" :class="HR_H2">Bank change</h2>
                    <span :class="HR_CHIP.amber">Waiting for confirmation</span>
                </div>
                <div class="flex flex-col gap-1.5">
                    <p class="font-semibold" data-test="bank-compare">
                        Recorded:
                        {{
                            file.bank.confirmed
                                ? `${file.bank.confirmed.bankName} ${file.bank.confirmed.mask.replace('Account ', '')}`
                                : notGiven
                        }}
                        · New: {{ file.bank.waiting.bankName }}
                        {{ file.bank.waiting.mask.replace('Account ', '') }}
                    </p>
                    <p :class="SUB">
                        Entered by {{ file.bank.waiting.enteredBy }},
                        {{ timeLabel(file.bank.waiting.enteredAt) }}
                    </p>
                    <MaskedValue
                        v-if="!file.bank.waiting.enteredByMe && file.canManage"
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
                </div>
                <div
                    v-if="file.bank.waiting.enteredByMe"
                    class="flex flex-wrap items-center justify-between gap-2"
                >
                    <p :class="SUB" data-test="someone-else">
                        Someone else confirms this.
                    </p>
                    <button
                        type="button"
                        :class="HR_LINK.red"
                        data-test="bank-withdraw"
                        @click="startBankDecision('withdraw')"
                    >
                        Withdraw
                    </button>
                </div>
                <div
                    v-else-if="file.canManage"
                    class="flex flex-wrap items-center gap-4"
                >
                    <Button
                        data-test="bank-confirm"
                        :disabled="!waitingShown"
                        @click="startBankDecision('confirm')"
                        >Confirm</Button
                    >
                    <button
                        type="button"
                        :class="HR_LINK.red"
                        data-test="bank-reject"
                        @click="startBankDecision('reject')"
                    >
                        Reject
                    </button>
                    <p
                        v-if="!waitingShown"
                        :class="SUB"
                        data-test="show-before-confirm"
                    >
                        Show the new account number to check it before you
                        confirm.
                    </p>
                </div>
            </section>
            <section
                v-if="bankCorrections.length"
                :class="[HR_CARD, PAD]"
                aria-label="Corrections waiting"
            >
                <h2 :class="HR_H2">Bank correction from staff</h2>
                <p :class="SUB">
                    Applying it makes a bank change that a third person
                    confirms.
                </p>
                <ul class="divide-y divide-border/60">
                    <li
                        v-for="c in bankCorrections"
                        :key="c.id"
                        :class="ROW"
                        data-test="correction"
                    >
                        <span
                            class="flex min-w-0 flex-1 basis-64 flex-col gap-1"
                        >
                            <span class="font-semibold"
                                >{{ c.kindLabel }}: {{ c.new }}</span
                            >
                            <span class="text-[12.5px] text-muted-foreground">{{
                                dots(
                                    `Recorded: ${c.recorded}`,
                                    c.reasonLabel,
                                    c.hasNote && 'note given',
                                    `asked by ${c.askedBy}`,
                                )
                            }}</span>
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
                        </span>
                        <span
                            v-if="file.canManage"
                            class="flex items-center gap-4"
                        >
                            <button
                                type="button"
                                :class="HR_LINK.red"
                                @click="startCorrectionDecision(c, 'reject')"
                            >
                                Reject
                            </button>
                            <Button
                                variant="outline"
                                :class="HR_ROW"
                                @click="startCorrectionDecision(c, 'apply')"
                                >Apply</Button
                            >
                        </span>
                    </li>
                </ul>
            </section>
            <section
                :class="[HR_CARD, PAD]"
                aria-labelledby="bank-title"
                data-test="bank-confirmed"
            >
                <div :class="HEAD">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 id="bank-title" :class="HR_H2">Bank details</h2>
                        <span v-if="file.bank.confirmed" :class="HR_CHIP.green"
                            >Confirmed</span
                        >
                    </div>
                    <Button
                        v-if="
                            file.canManage &&
                            !file.bank.waiting &&
                            w.kind === 'staff'
                        "
                        data-test="enter-bank"
                        @click="openBank"
                        >{{
                            file.bank.confirmed
                                ? 'Change bank details'
                                : 'Enter bank details'
                        }}</Button
                    >
                </div>
                <div v-if="file.bank.confirmed" :class="ROW">
                    <span class="font-semibold">{{
                        file.bank.confirmed.bankName
                    }}</span>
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
                <p v-else :class="SUB">
                    No bank details yet. Enter them here; someone else confirms
                    them before they are used.
                </p>
            </section>
        </template>

        <!-- Documents (HR-4b) -->
        <section
            v-if="file.tab === 'documents'"
            :class="[HR_CARD, PAD]"
            aria-labelledby="documents-title"
        >
            <div :class="HEAD">
                <h2 id="documents-title" :class="HR_H2">Documents</h2>
                <Button
                    v-if="file.canManage"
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
        <ChecklistTab
            v-if="file.tab === 'checklist' && file.checklist"
            :periods="file.checklist"
            :worker-id="w.id"
            :can-manage="file.canManage"
        />

        <!-- Leave, Credentials, Pay, Letters, Locum pay -->
        <StaffFileMore
            v-if="file.more"
            :tab="file.tab"
            :more="file.more"
            :worker-id="w.id"
        />

        <!-- HR-12: a generic CSV for an outside HR product, for everyone at once -->
        <OutsideExportCard v-if="canManage && file.tab === 'employment'" />

        <!-- Add a document -->
        <HrFormDialog
            v-model:open="upload.open"
            title="Add a document"
            :hero="{
                label: 'Document',
                value:
                    labelOf(file.options.documentCategories, upload.category) ||
                    'Choose the type',
                detail: 'PDF, JPG or PNG, up to 10 MB. Stored encrypted; the file name is not kept.',
            }"
            data-test="document-sheet"
        >
            <form
                id="document-form"
                class="grid gap-4"
                @submit.prevent="sendUpload"
            >
                <section class="grid min-w-0 gap-3">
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
                                v-for="c in file.options.documentCategories"
                                :key="c.value"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-auto min-h-11 rounded-full whitespace-normal sm:min-h-8"
                                :class="
                                    sfPill(upload.category === String(c.value))
                                "
                                :aria-pressed="
                                    upload.category === String(c.value)
                                "
                                @click="upload.category = String(c.value)"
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
                            <InputError :message="errors.issued_on" />
                        </div>
                        <div class="grid min-w-0 gap-1.5">
                            <Label for="document-expires"
                                >Expiry date (optional)</Label
                            >
                            <DateField
                                id="document-expires"
                                v-model="upload.expiresOn"
                            />
                            <InputError :message="errors.expires_on" />
                        </div>
                    </div>
                </section>
                <section class="grid min-w-0 gap-3">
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
            <template #foot>
                <Button
                    type="button"
                    variant="secondary"
                    @click="upload.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="document-form"
                    :disabled="upload.processing || !upload.file"
                    data-test="document-save"
                    >{{
                        upload.processing ? 'Adding…' : 'Add document'
                    }}</Button
                >
            </template>
        </HrFormDialog>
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
            @update:open="(v: boolean) => !v && (removal.document = null)"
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
        <!-- Probation: confirm or extend -->
        <HrFormDialog
            v-if="file.probation"
            v-model:open="probation.open"
            title="Confirm staff"
            :hero="{
                label: `Probation ${file.probation.daysLeft < 0 ? 'ended' : 'ends'} ${dateLabel(file.probation.endsOn)}`,
                value: w.name,
                detail: who,
            }"
            data-test="probation-dialog"
        >
            <form
                id="probation-form"
                class="grid gap-4"
                @submit.prevent="saveProbation"
            >
                <ErrorState
                    v-if="errors.records || errors.edit_reason"
                    :message="errors.records ?? errors.edit_reason ?? ''"
                />
                <div class="grid gap-1.5">
                    <Label as="span" class="font-semibold">Result</Label>
                    <PolicyTabs
                        v-model="probation.result"
                        :options="[
                            { value: 'confirm', label: 'Confirm' },
                            { value: 'extend', label: 'Extend probation' },
                        ]"
                        label="Result"
                        remember="hr-probation-result"
                    />
                </div>
                <div
                    v-if="probation.result === 'confirm'"
                    class="grid min-w-0 gap-1.5"
                >
                    <Label for="probation-confirmed">Confirmed from</Label>
                    <DateField
                        id="probation-confirmed"
                        v-model="probation.confirmOn"
                        :aria-invalid="!!errors.confirmed_on"
                    />
                    <InputError :message="errors.confirmed_on" />
                </div>
                <div v-else class="grid min-w-0 gap-1.5">
                    <Label for="probation-extend">New probation end date</Label>
                    <DateField
                        id="probation-extend"
                        v-model="probation.extendTo"
                        :aria-invalid="!!errors.probation_ends_on"
                    />
                    <InputError :message="errors.probation_ends_on" />
                </div>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="secondary"
                    @click="probation.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="probation-form"
                    :disabled="
                        probation.processing ||
                        !(probation.result === 'confirm'
                            ? probation.confirmOn
                            : probation.extendTo)
                    "
                    data-test="probation-save"
                    >{{
                        probation.processing
                            ? 'Saving…'
                            : probation.result === 'confirm'
                              ? 'Confirm staff'
                              : 'Extend probation'
                    }}</Button
                >
            </template>
        </HrFormDialog>
        <!-- Renew contract -->
        <HrFormDialog
            v-if="file.contractEnding"
            v-model:open="renewal.open"
            title="Renew contract"
            :hero="{
                label: `${file.contractEnding.typeLabel} · until ${dateLabel(file.contractEnding.endsOn)}`,
                value: w.name,
                detail: `The new period starts on ${dateLabel(file.contractEnding.startsOn)}. The current one stays on record.`,
            }"
            data-test="renew-dialog"
        >
            <form
                id="renew-form"
                class="grid gap-4"
                @submit.prevent="saveRenewal"
            >
                <ErrorState
                    v-if="errors.records || errors.starts_on"
                    :message="errors.records ?? errors.starts_on ?? ''"
                />
                <div
                    v-if="file.contractEnding.types.length > 1"
                    class="grid gap-1.5"
                >
                    <Label as="span" class="font-semibold"
                        >New employment type</Label
                    >
                    <PolicyTabs
                        v-model="renewal.type"
                        :options="file.contractEnding.types"
                        label="New employment type"
                        remember="hr-renew-type"
                    />
                    <InputError :message="errors.type" />
                </div>
                <div
                    v-if="renewal.type !== 'permanent'"
                    class="grid min-w-0 gap-1.5"
                >
                    <Label for="renew-end">New end date</Label>
                    <DateField
                        id="renew-end"
                        v-model="renewal.endsOn"
                        :aria-invalid="!!errors.ends_on"
                    />
                    <InputError :message="errors.ends_on" />
                </div>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="secondary"
                    @click="renewal.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="renew-form"
                    :disabled="
                        renewal.processing ||
                        (renewal.type !== 'permanent' && !renewal.endsOn)
                    "
                    data-test="renew-save"
                    >{{
                        renewal.processing ? 'Renewing…' : 'Renew contract'
                    }}</Button
                >
            </template>
        </HrFormDialog>
        <!-- Employment period -->
        <HrFormDialog
            v-model:open="period.open"
            :title="
                period.editing
                    ? 'Change employment period'
                    : 'Add employment period'
            "
            :hero="{
                label: 'Employment period',
                value: periodTitle,
                detail: 'Ending a period changes nothing on the KPJaya account.',
            }"
            data-test="period-sheet"
        >
            <form
                id="period-form"
                class="grid gap-4"
                @submit.prevent="savePeriod"
            >
                <ErrorState v-if="errors.records" :message="errors.records" />
                <section class="grid min-w-0 gap-3">
                    <div class="grid gap-1.5">
                        <Label for="period-type"
                            ><span id="period-type-label">Type</span></Label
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
                                :class="sfPill(period.type === String(t.value))"
                                :aria-pressed="period.type === String(t.value)"
                                @click="period.type = String(t.value)"
                                >{{ t.label }}</Button
                            >
                        </div>
                        <InputError :message="errors.type" />
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid min-w-0 gap-1.5">
                            <Label for="period-start">Start date</Label>
                            <DateField
                                id="period-start"
                                v-model="period.startsOn"
                                :aria-invalid="!!errors.starts_on"
                            />
                            <InputError :message="errors.starts_on" />
                        </div>
                        <div class="grid min-w-0 gap-1.5">
                            <Label for="period-end">End date (optional)</Label>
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
                            <InputError :message="errors.probation_ends_on" />
                        </div>
                        <div class="grid min-w-0 gap-1.5">
                            <Label for="period-confirmed"
                                >Confirmed on (optional)</Label
                            >
                            <DateField
                                id="period-confirmed"
                                v-model="period.confirmedOn"
                            />
                            <InputError :message="errors.confirmed_on" />
                        </div>
                    </div>
                </section>
                <div v-if="period.endsOn" class="grid gap-1.5">
                    <Label for="period-end-reason">Why it ended</Label>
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
                <section class="grid gap-1.5">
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
            <template #foot>
                <Button
                    type="button"
                    variant="secondary"
                    @click="period.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="period-form"
                    :disabled="period.processing"
                    data-test="period-save"
                    >{{ period.processing ? 'Saving…' : 'Save' }}</Button
                >
            </template>
        </HrFormDialog>

        <!-- Position -->
        <HrFormDialog
            v-model:open="position.open"
            title="Add position"
            :hero="{
                label: 'Position',
                value: position.title.trim() || 'New position',
                detail: 'The job title in Staff and access is not changed.',
            }"
            data-test="position-sheet"
        >
            <form
                id="position-form"
                class="grid gap-4"
                @submit.prevent="savePosition"
            >
                <ErrorState v-if="errors.records" :message="errors.records" />
                <section class="grid min-w-0 gap-3">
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
                                    ...file.options.departments.map((d) => ({
                                        value: String(d.id),
                                        label: d.name,
                                    })),
                                ]"
                            />
                            <InputError :message="errors.department_id" />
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
                            <InputError :message="errors.reports_to" />
                        </div>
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
                </section>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="secondary"
                    @click="position.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="position-form"
                    :disabled="position.processing"
                    >{{
                        position.processing ? 'Saving…' : 'Add position'
                    }}</Button
                >
            </template>
        </HrFormDialog>

        <!-- Personal details -->
        <HrFormDialog
            v-model:open="personal.open"
            title="Edit personal details"
            :hero="{
                label: 'Personal details',
                value: personal.legalName.trim() || w.name,
                detail: 'Hidden values are not filled in. Leave a field empty to keep what is recorded.',
            }"
            data-test="personal-sheet"
        >
            <form
                id="personal-form"
                class="grid gap-4"
                @submit.prevent="savePersonal"
            >
                <ErrorState v-if="errors.records" :message="errors.records" />
                <section class="grid min-w-0 gap-3">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid min-w-0 gap-1.5">
                            <Label for="personal-legal">Legal name</Label>
                            <Input
                                id="personal-legal"
                                v-model="personal.legalName"
                                class="max-lg:h-11"
                                autocomplete="off"
                            />
                            <InputError :message="errors.legal_name" />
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
                            <InputError :message="errors.preferred_name" />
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
                                    sfPill(personal.identityKind === k.value)
                                "
                                :aria-pressed="
                                    personal.identityKind === k.value
                                "
                                @click="personal.identityKind = k.value"
                                >{{ k.label }}</Button
                            >
                        </div>
                        <InputError :message="errors.identity_kind" />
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
                                :aria-invalid="!!errors.identity_number"
                            />
                            <InputError :message="errors.identity_number" />
                        </div>
                        <div
                            v-if="personal.identityKind === 'passport'"
                            class="grid min-w-0 gap-1.5"
                        >
                            <Label for="personal-passport-country"
                                >Issuing country (2-letter code)</Label
                            >
                            <Input
                                id="personal-passport-country"
                                v-model="personal.passportCountry"
                                maxlength="2"
                                class="uppercase max-lg:h-11"
                            />
                            <InputError :message="errors.passport_country" />
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid min-w-0 gap-1.5">
                            <Label for="personal-dob">Date of birth</Label>
                            <DateField
                                id="personal-dob"
                                v-model="personal.dateOfBirth"
                            />
                            <InputError :message="errors.date_of_birth" />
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
                            <InputError :message="errors.nationality" />
                        </div>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="personal-phone">Personal phone</Label>
                        <Input
                            id="personal-phone"
                            v-model="personal.personalPhone"
                            class="max-lg:h-11"
                            type="tel"
                        />
                        <InputError :message="errors.personal_phone" />
                    </div>
                </section>
                <fieldset class="grid min-w-0 gap-3">
                    <legend class="sr-only">Tax, EPF and SOCSO</legend>
                    <p class="text-[15px] font-semibold" aria-hidden="true">
                        Tax, EPF and SOCSO
                    </p>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div
                            v-for="n in STATUTORY"
                            :key="n.key"
                            class="grid min-w-0 content-start gap-1.5"
                        >
                            <Label :for="`personal-${n.key}`">{{
                                n.label
                            }}</Label>
                            <Input
                                :id="`personal-${n.key}`"
                                v-model="personal[n.key]"
                                maxlength="20"
                                autocomplete="off"
                                class="max-lg:h-11"
                                :aria-invalid="!!errors[n.field]"
                            />
                            <InputError :message="errors[n.field]" />
                        </div>
                    </div>
                </fieldset>
                <fieldset class="grid min-w-0 gap-3">
                    <legend class="sr-only">Address</legend>
                    <p class="text-[15px] font-semibold" aria-hidden="true">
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
                                :message="errors[`address.${part.key}`]"
                            />
                        </div>
                    </div>
                </fieldset>
                <fieldset class="grid min-w-0 gap-3">
                    <legend class="sr-only">Emergency contact</legend>
                    <p class="text-[15px] font-semibold" aria-hidden="true">
                        Emergency contact
                    </p>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="grid min-w-0 gap-1.5">
                            <Label for="personal-em-name">Name</Label>
                            <Input
                                id="personal-em-name"
                                v-model="personal.emName"
                                class="max-lg:h-11"
                            />
                            <InputError
                                :message="errors['emergency_contact.name']"
                            />
                        </div>
                        <div class="grid min-w-0 gap-1.5">
                            <Label for="personal-em-rel">Relationship</Label>
                            <Input
                                id="personal-em-rel"
                                v-model="personal.emRelationship"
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
                        <Label for="personal-em-phone">Phone</Label>
                        <Input
                            id="personal-em-phone"
                            v-model="personal.emPhone"
                            class="max-lg:h-11"
                            type="tel"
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
                    @click="personal.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="personal-form"
                    :disabled="personal.processing"
                    data-test="personal-save"
                    >{{ personal.processing ? 'Saving…' : 'Save' }}</Button
                >
            </template>
        </HrFormDialog>

        <!-- Bank details -->
        <HrFormDialog
            v-model:open="bankForm.open"
            :title="
                file.bank.confirmed
                    ? 'Change bank details'
                    : 'Enter bank details'
            "
            :hero="{
                label: 'Bank details',
                value: bankTitle,
                detail: 'Someone other than you and the staff member confirms it.',
            }"
            data-test="bank-sheet"
        >
            <form id="bank-form" class="grid gap-4" @submit.prevent="saveBank">
                <ErrorState
                    v-if="errors.bank || errors.records"
                    :message="errors.bank ?? errors.records ?? ''"
                />
                <section class="grid min-w-0 gap-3">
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
                            <Label for="bank-holder">Account holder</Label>
                            <Input
                                id="bank-holder"
                                v-model="bankForm.holder"
                                class="max-lg:h-11"
                                :aria-invalid="!!errors.holder"
                            />
                            <InputError :message="errors.holder" />
                        </div>
                        <div class="grid min-w-0 gap-1.5">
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
                    </div>
                </section>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="secondary"
                    @click="bankForm.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="bank-form"
                    :disabled="bankForm.processing"
                    data-test="bank-save"
                    >{{
                        bankForm.processing
                            ? 'Saving…'
                            : 'Save for confirmation'
                    }}</Button
                >
            </template>
        </HrFormDialog>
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
            <div v-if="bankDecision.decision === 'reject'" class="grid gap-1.5">
                <Label for="bank-reject-reason">Why it is rejected</Label>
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
                correctionDecision.decision === 'apply' ? 'Apply' : 'Reject'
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
                (v: boolean) => !v && (correctionDecision.correction = null)
            "
            @confirm="sendCorrectionDecision"
        >
            <div
                v-if="correctionDecision.decision === 'reject'"
                class="grid gap-1.5"
            >
                <Label for="correction-reject-reason">Why it is rejected</Label>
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
        <!-- A locum's sign-in -->
        <HrFormDialog
            v-model:open="signIn.open"
            title="Ask for a sign-in"
            :hero="{
                label: 'KPJaya sign-in',
                value: w.name,
                detail: 'The account administrator creates the account on the Staff page. HR creates no account.',
            }"
            width="sm:max-w-[520px]"
            data-test="sign-in-sheet"
        >
            <form
                id="sign-in-form"
                class="grid gap-4"
                @submit.prevent="askSignIn"
            >
                <ErrorState v-if="errors.records" :message="errors.records" />
                <fieldset
                    class="grid gap-2"
                    aria-describedby="locum-sign-in-role-error"
                >
                    <legend class="mb-1.5 text-[13px] font-medium">
                        Sign-in for
                    </legend>
                    <label
                        v-for="r in SIGN_IN_ROLES"
                        :key="r.value"
                        class="kp-option"
                    >
                        <input
                            v-model="signIn.role"
                            type="radio"
                            name="locum-sign-in-role"
                            :value="r.value"
                            class="size-4 shrink-0 accent-primary"
                            :data-test="r.test"
                        />
                        <span class="min-w-0"
                            ><span class="block font-semibold">{{
                                r.label
                            }}</span
                            ><span
                                class="block text-[12.5px] font-normal text-muted-foreground"
                                >{{ r.note }}</span
                            ></span
                        >
                    </label>
                    <InputError
                        id="locum-sign-in-role-error"
                        :message="errors.role"
                    />
                </fieldset>
                <div class="grid gap-1.5">
                    <Label for="locum-sign-in-email"
                        >Email the locum will sign in with</Label
                    >
                    <Input
                        id="locum-sign-in-email"
                        v-model="signIn.email"
                        type="email"
                        autocomplete="off"
                        class="max-lg:h-11"
                        :aria-invalid="!!errors.email"
                    />
                    <InputError :message="errors.email" />
                </div>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="secondary"
                    @click="signIn.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="sign-in-form"
                    :disabled="signIn.processing"
                    data-test="ask-sign-in"
                    >{{
                        signIn.processing ? 'Asking…' : 'Ask for a sign-in'
                    }}</Button
                >
            </template>
        </HrFormDialog>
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
    </StaffFilesFrame>
</template>
