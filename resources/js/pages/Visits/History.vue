<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import IssuePrintButton from '@/components/billing/IssuePrintButton.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import { formatDate } from '@/lib/presentation';
import { myr } from '@/types/billing';
import type { VisitHistoryPage } from '@/types/visitHistory';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Patient Registration', href: '/registration' }],
    },
});

const props = defineProps<{ history: VisitHistoryPage }>();

const page = usePage();
const tab = ref('all');
// BIL-5b: billing prints are recorded; the old print address only redirects to Issued copies (BIL-14).
const issueUrl = (url: string) => url.replace(/\/print$/, '/issue');
type TabBadge = { text: string; tone: 'neutral' | 'amber' | 'green' };
// Page review 25 (owner, 8 Dec 2026, layout C additions): each tab carries a small badge, so the reader sees what
// changed, what prints and how the bill stands without opening every tab.
const changed = (rows: Array<{ changeState: string }>) =>
    rows.filter((row) => row.changeState !== 'unchanged').length;
const printable = computed(
    () =>
        (props.history.medicalCertificate ? 1 : 0) +
        (props.history.financial?.printUrl ? 1 : 0) +
        (props.history.financial?.payments.filter((p) => p.printUrl).length ??
            0),
);
const billBadge = computed((): TabBadge | null => {
    const state = props.history.financial?.state;

    if (!state) {
        return null;
    }

    if (state.due_now > 0) {
        return { text: `${myr(state.due_now)} due`, tone: 'amber' };
    }

    return state.deferred > 0
        ? { text: 'Pay later owed', tone: 'amber' }
        : { text: 'Settled', tone: 'green' };
});
const countBadges = (count: number, changes: number): TabBadge[] => [
    { text: String(count), tone: 'neutral' },
    ...(changes > 0
        ? [{ text: `${changes} changed`, tone: 'amber' as const }]
        : []),
];
const tabs = computed(
    (): Array<{ value: string; label: string; badges: TabBadge[] }> => [
        { value: 'all', label: 'All', badges: [] },
        { value: 'consultation', label: 'Consultation', badges: [] },
        {
            value: 'items',
            label: 'Items',
            badges: countBadges(
                props.history.medicines.length,
                changed(props.history.medicines),
            ),
        },
        {
            value: 'services',
            label: 'Services',
            badges: countBadges(
                props.history.services.length,
                changed(props.history.services),
            ),
        },
        {
            value: 'documents',
            label: 'Documents',
            badges: printable.value
                ? [{ text: String(printable.value), tone: 'neutral' }]
                : [],
        },
        // Page review 25 (owner, 8 Dec 2026, layout C): the bill is its own tab, offered only to people who may see it.
        ...(props.history.canSeeFinancial
            ? [
                  {
                      value: 'bill',
                      label: 'Bill',
                      badges: billBadge.value ? [billBadge.value] : [],
                  },
              ]
            : []),
    ],
);
const badgeClass: Record<TabBadge['tone'], string> = {
    neutral: 'bg-card text-muted-foreground dark:bg-white/10',
    amber: 'bg-amber-100 text-amber-800 dark:bg-amber-400/15 dark:text-amber-300',
    green: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-400/15 dark:text-emerald-300',
};
// Minutes as "Under 1 min", "39 min", "1 h 20 min" or "2 days" (a carried-over visit).
const duration = (minutes: number) =>
    minutes < 1
        ? 'Under 1 min'
        : minutes < 60
          ? `${minutes} min`
          : minutes < 1440
            ? `${Math.floor(minutes / 60)} h${minutes % 60 ? ` ${minutes % 60} min` : ''}`
            : `${Math.floor(minutes / 1440)} days`;
const timeline = computed(() => props.history.visit.timeline);
const mc = computed(() => props.history.medicalCertificate ?? null);
const mcDates = computed(() =>
    mc.value
        ? mc.value.startDate === mc.value.endDate
            ? formatDate(mc.value.startDate)
            : `${formatDate(mc.value.startDate)} to ${formatDate(mc.value.endDate)}`
        : '',
);
const show = (
    name: 'consultation' | 'items' | 'services' | 'documents' | 'bill',
) => tab.value === 'all' || tab.value === name;
// The Documents tab drops "No printable documents" when it already offers the MC page.
const canOpenMc = computed(
    () =>
        !!props.history.consultation &&
        page.props.auth.permissions.some((p) =>
            [
                'medical_certificates.view.own',
                'medical_certificates.view.branch',
            ].includes(p),
        ),
);
const softCard =
    'rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';

const text = (value: number | string | null | undefined, suffix = '') =>
    value === null || value === undefined || value === ''
        ? 'Not recorded'
        : `${value}${suffix}`;
const medicineLine = (
    medicine: VisitHistoryPage['medicines'][number],
): string =>
    [medicine.dosage, medicine.frequency, medicine.duration, medicine.route]
        .filter(Boolean)
        .join(' | ');
const dispensedLine = (
    medicine: VisitHistoryPage['medicines'][number],
): string =>
    [
        medicine.dispensed?.dosage,
        medicine.dispensed?.frequency,
        medicine.dispensed?.duration,
        medicine.dispensed?.route,
    ]
        .filter(Boolean)
        .join(' | ');
const changeLabel = (state: string, source: string) =>
    state === 'removed'
        ? 'Removed by CA'
        : source === 'ca'
          ? 'Added by CA'
          : state === 'edited'
            ? 'Edited by CA'
            : '';
const statusLabel = (value: string | null) =>
    value ? value.replaceAll('_', ' ') : 'Not recorded';
const totals = computed(() => {
    const state = props.history.financial?.state;

    return state
        ? ([
              ['Total', state.total],
              ['Self-pay received', state.self_pay],
              ['Panel responsibility', state.panel],
              ['Pay later still owed', state.deferred],
          ] as Array<[string, number]>)
        : [];
});
</script>

<template>
    <Head :title="`Visit ${history.visit.visitNumber}`" />
    <main class="flex flex-1 flex-col gap-4 px-4 py-5 sm:px-6 lg:px-8">
        <!-- Page review 25 (owner, 8 Dec 2026, layout C): one header; the patient and visit in a blue card on the left; the
             record on the right under sliding pill tabs, with the bill as its own tab for billing roles. -->
        <header class="flex flex-wrap items-center gap-x-3 gap-y-2">
            <BackLink
                :href="history.links.back"
                :label="history.links.backLabel"
            />
            <h1
                class="text-[22px] leading-tight font-semibold tracking-[-0.02em]"
            >
                Completed visit
                <span class="whitespace-nowrap">{{
                    history.visit.visitNumber
                }}</span>
            </h1>
            <StatusBadge
                status="completed"
                label="Completed · read only"
                tone="neutral"
            />
        </header>

        <div
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,300px)_minmax(0,1fr)]"
        >
            <aside class="flex flex-col gap-4" data-testid="history-patient">
                <section
                    class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 text-sm shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))] dark:ring-1 dark:ring-white/5"
                    data-testid="history-visit-card"
                >
                    <p class="text-[12.5px] text-muted-foreground">
                        {{ text(history.visit.completedAt) }} ·
                        {{ history.visit.branch }}
                    </p>
                    <p
                        class="mt-1 text-[17px] font-semibold tracking-[-0.01em] break-words"
                    >
                        {{ history.patient.name }}
                    </p>
                    <p class="text-[12.5px] text-muted-foreground">
                        {{ history.patient.patientNumber }}
                        <template v-if="history.patient.age">
                            · {{ history.patient.age }}
                        </template>
                        <template v-if="history.patient.sex">
                            ·
                            <span class="capitalize">{{
                                history.patient.sex
                            }}</span>
                        </template>
                    </p>
                    <ActionLink
                        v-if="history.patient.profileUrl"
                        :href="history.patient.profileUrl"
                        class="mt-1 -ml-2"
                        >View profile</ActionLink
                    >
                    <!-- Page review 25 (owner, 8 Dec 2026, C): time in clinic, split into waiting and seen to done. -->
                    <div
                        v-if="timeline.totalMinutes !== null"
                        class="mt-3 border-t border-primary/10 pt-3"
                        data-testid="history-timeline"
                    >
                        <p class="flex items-baseline gap-1.5">
                            <span
                                class="text-[26px] leading-none font-semibold tracking-[-0.02em] tabular-nums"
                                >{{ duration(timeline.totalMinutes) }}</span
                            >
                            <span class="text-[12.5px] text-muted-foreground"
                                >in clinic</span
                            >
                        </p>
                        <template
                            v-if="
                                timeline.waitedMinutes !== null &&
                                timeline.seenToDoneMinutes !== null
                            "
                        >
                            <div
                                class="mt-2 flex h-2 gap-0.5 overflow-hidden rounded-full"
                                aria-hidden="true"
                            >
                                <span
                                    class="rounded-full bg-primary/35"
                                    :style="{
                                        flexGrow: Math.max(
                                            timeline.waitedMinutes,
                                            1,
                                        ),
                                    }"
                                />
                                <span
                                    class="rounded-full bg-primary"
                                    :style="{
                                        flexGrow: Math.max(
                                            timeline.seenToDoneMinutes,
                                            1,
                                        ),
                                    }"
                                />
                            </div>
                            <p
                                class="mt-1.5 flex flex-wrap justify-between gap-x-2 text-[12px] text-muted-foreground"
                            >
                                <span
                                    >Waiting
                                    {{ duration(timeline.waitedMinutes) }}</span
                                >
                                <span
                                    >Seen to done
                                    {{
                                        duration(timeline.seenToDoneMinutes)
                                    }}</span
                                >
                            </p>
                        </template>
                        <p
                            class="mt-0.5 flex flex-wrap justify-between gap-x-2 text-[12px] text-muted-foreground tabular-nums"
                        >
                            <span>In {{ timeline.registered }}</span>
                            <span v-if="timeline.seen"
                                >Seen {{ timeline.seen }}</span
                            >
                            <span v-if="timeline.completed"
                                >Out {{ timeline.completed }}</span
                            >
                        </p>
                    </div>
                    <dl
                        class="mt-3 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1.5 border-t border-primary/10 pt-3"
                    >
                        <dt class="text-muted-foreground">Visit</dt>
                        <dd class="tabular-nums">
                            {{ history.visit.visitNumber }}
                        </dd>
                        <dt class="text-muted-foreground">Type</dt>
                        <dd class="capitalize">{{ history.visit.type }}</dd>
                        <dt class="text-muted-foreground">Doctor</dt>
                        <dd>{{ text(history.visit.doctor) }}</dd>
                        <dt class="text-muted-foreground">Coverage</dt>
                        <dd>{{ history.visit.coverage }}</dd>
                        <dt class="text-muted-foreground">Reason</dt>
                        <dd>{{ text(history.visit.reason) }}</dd>
                        <dt class="text-muted-foreground">Registered</dt>
                        <dd>{{ history.visit.registeredAt }}</dd>
                        <dt class="text-muted-foreground">Completed</dt>
                        <dd>{{ text(history.visit.completedAt) }}</dd>
                    </dl>
                </section>
                <div
                    class="flex flex-col gap-2 text-sm"
                    data-testid="history-header-actions"
                >
                    <ActionLink
                        v-if="
                            history.consultation &&
                            page.props.auth.permissions.some((p) =>
                                [
                                    'medical_certificates.view.own',
                                    'medical_certificates.view.branch',
                                ].includes(p),
                            )
                        "
                        :href="`/visits/${history.visit.visitNumber}/medical-certificates`"
                        variant="outline"
                        class="w-full justify-start max-sm:h-11"
                        >Medical certificates</ActionLink
                    >
                    <ActionLink
                        v-if="history.links.consultation"
                        :href="history.links.consultation"
                        variant="outline"
                        class="w-full justify-start max-sm:h-11"
                        >Consultation notes</ActionLink
                    >
                    <ActionLink
                        v-if="history.links.billing"
                        :href="history.links.billing"
                        variant="outline"
                        class="w-full justify-start max-sm:h-11"
                        >Open billing</ActionLink
                    >
                    <ActionLink
                        v-if="history.links.billView"
                        :href="history.links.billView"
                        variant="outline"
                        class="w-full justify-start max-sm:h-11"
                        data-testid="history-view-bill"
                        >View bill</ActionLink
                    >
                </div>
            </aside>

            <section class="min-w-0" :class="softCard">
                <div
                    role="tablist"
                    aria-label="Visit history content"
                    class="relative mb-4 inline-flex max-w-full [scrollbar-width:none] items-center gap-0.5 overflow-x-auto rounded-full bg-muted p-1 sm:flex-wrap"
                >
                    <SlidingPill />
                    <button
                        v-for="item in tabs"
                        :key="item.value"
                        type="button"
                        role="tab"
                        :aria-selected="tab === item.value"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            tab === item.value
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        @click="tab = item.value"
                    >
                        {{ item.label }}
                        <span
                            v-for="badge in item.badges"
                            :key="badge.text"
                            class="rounded-full px-1.5 py-px text-[11px] font-medium tabular-nums"
                            :class="badgeClass[badge.tone]"
                            >{{ badge.text }}</span
                        >
                    </button>
                </div>

                <div
                    v-if="show('consultation')"
                    data-testid="history-consultation"
                    class="mb-5"
                >
                    <h2 class="mb-2 text-sm font-semibold">Consultation</h2>
                    <p
                        v-if="!history.consultation"
                        class="text-sm text-muted-foreground"
                    >
                        No consultation record for this visit.
                    </p>
                    <div v-else class="grid gap-3 text-sm">
                        <div class="text-xs text-muted-foreground">
                            {{ text(history.consultation.doctor) }} ·
                            {{ history.consultation.startedAt }}
                        </div>
                        <dl
                            class="grid grid-cols-2 gap-2 rounded-[10px] bg-card-quiet p-3 sm:grid-cols-4"
                        >
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Blood pressure
                                </dt>
                                <dd>
                                    {{
                                        history.consultation.vitals
                                            .systolicBp === null
                                            ? 'Not recorded'
                                            : `${history.consultation.vitals.systolicBp}/${history.consultation.vitals.diastolicBp ?? '–'} mmHg`
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Pulse
                                </dt>
                                <dd>
                                    {{
                                        text(
                                            history.consultation.vitals
                                                .pulseBpm,
                                            ' bpm',
                                        )
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Temperature
                                </dt>
                                <dd>
                                    {{
                                        text(
                                            history.consultation.vitals
                                                .temperatureCelsius,
                                            ' °C',
                                        )
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    SpO₂
                                </dt>
                                <dd>
                                    {{
                                        text(
                                            history.consultation.vitals
                                                .spo2Percent,
                                            '%',
                                        )
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Weight
                                </dt>
                                <dd>
                                    {{
                                        text(
                                            history.consultation.vitals
                                                .weightKg,
                                            ' kg',
                                        )
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Height
                                </dt>
                                <dd>
                                    {{
                                        text(
                                            history.consultation.vitals
                                                .heightCm,
                                            ' cm',
                                        )
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    BMI
                                </dt>
                                <dd>
                                    {{ text(history.consultation.vitals.bmi) }}
                                </dd>
                            </div>
                        </dl>
                        <div>
                            <div
                                class="text-[13px] font-semibold text-muted-foreground"
                            >
                                Diagnoses
                            </div>
                            <p
                                v-if="!history.consultation.diagnoses.length"
                                class="text-muted-foreground"
                            >
                                None recorded
                            </p>
                            <ul v-else class="list-disc pl-5">
                                <li
                                    v-for="(diagnosis, index) in history
                                        .consultation.diagnoses"
                                    :key="index"
                                >
                                    {{ diagnosis.text }}
                                    <span
                                        v-if="diagnosis.code"
                                        class="text-xs text-muted-foreground"
                                        >({{ diagnosis.code }})</span
                                    >
                                    <span
                                        v-if="diagnosis.isPrimary"
                                        class="ml-1 text-xs font-medium text-success"
                                        >Primary</span
                                    >
                                </li>
                            </ul>
                        </div>
                        <div>
                            <div
                                class="text-[13px] font-semibold text-muted-foreground"
                            >
                                Clinical note
                            </div>
                            <p class="whitespace-pre-wrap">
                                {{ text(history.consultation.note) }}
                            </p>
                        </div>
                    </div>
                </div>

                <div
                    v-if="show('items')"
                    data-testid="history-items"
                    class="mb-5"
                >
                    <h2 class="mb-2 text-sm font-semibold">Items</h2>
                    <p
                        v-if="!history.medicines.length"
                        class="text-sm text-muted-foreground"
                    >
                        No medicines were ordered or dispensed.
                    </p>
                    <ul v-else class="divide-y rounded-lg border">
                        <li
                            v-for="(medicine, index) in history.medicines"
                            :key="index"
                            class="grid gap-1 p-3 text-sm"
                        >
                            <div
                                class="flex flex-wrap items-baseline justify-between gap-2"
                            >
                                <span class="font-medium">
                                    {{ medicine.name }}
                                    <span
                                        v-if="medicine.strength"
                                        class="text-xs font-normal text-muted-foreground"
                                        >{{ medicine.strength }}</span
                                    >
                                </span>
                                <StatusBadge
                                    v-if="
                                        changeLabel(
                                            medicine.changeState,
                                            medicine.source,
                                        )
                                    "
                                    status="ca_change"
                                    tone="accent"
                                    :label="
                                        changeLabel(
                                            medicine.changeState,
                                            medicine.source,
                                        )
                                    "
                                    data-testid="change-label"
                                />
                            </div>
                            <div
                                class="grid gap-2 sm:grid-cols-2"
                                data-testid="ordered-vs-dispensed"
                            >
                                <div
                                    class="rounded-[10px] bg-card-quiet p-2 text-xs"
                                    data-testid="ordered-side"
                                >
                                    <div class="font-medium">Ordered</div>
                                    <template
                                        v-if="medicine.quantityOrdered !== null"
                                    >
                                        <div>
                                            {{ medicine.quantityOrdered }}
                                            {{ medicine.unit }}
                                        </div>
                                        <div class="text-muted-foreground">
                                            {{ medicineLine(medicine) }}
                                        </div>
                                        <div
                                            v-if="medicine.instruction"
                                            class="text-muted-foreground"
                                        >
                                            {{ medicine.instruction }}
                                        </div>
                                        <div
                                            v-if="medicine.precaution"
                                            class="text-muted-foreground"
                                        >
                                            Precaution:
                                            {{ medicine.precaution }}
                                        </div>
                                    </template>
                                    <div v-else class="text-muted-foreground">
                                        Not ordered by a doctor
                                    </div>
                                </div>
                                <div
                                    class="rounded-[10px] bg-card-quiet p-2 text-xs"
                                    data-testid="dispensed-side"
                                >
                                    <div class="font-medium">Dispensed</div>
                                    <template v-if="medicine.dispensed">
                                        <div>
                                            <template
                                                v-if="medicine.dispensedPacks"
                                                >{{
                                                    medicine.dispensedPacks
                                                }}</template
                                            >
                                            <template v-else
                                                >{{
                                                    text(
                                                        medicine.dispensedQuantity,
                                                    )
                                                }}
                                                {{ medicine.unit }}</template
                                            >
                                            ({{
                                                statusLabel(
                                                    medicine.dispensedStatus,
                                                )
                                            }})
                                        </div>
                                        <div class="text-muted-foreground">
                                            {{ dispensedLine(medicine) }}
                                        </div>
                                        <div
                                            v-if="
                                                medicine.dispensed.instruction
                                            "
                                            class="text-muted-foreground"
                                        >
                                            {{ medicine.dispensed.instruction }}
                                        </div>
                                        <div
                                            v-if="medicine.dispensed.precaution"
                                            class="text-muted-foreground"
                                        >
                                            Precaution:
                                            {{ medicine.dispensed.precaution }}
                                        </div>
                                    </template>
                                    <div v-else class="text-muted-foreground">
                                        Not recorded
                                    </div>
                                </div>
                            </div>
                        </li>
                    </ul>
                </div>

                <div
                    v-if="show('services')"
                    data-testid="history-services"
                    class="mb-5"
                >
                    <h2 class="mb-2 text-sm font-semibold">Services</h2>
                    <p
                        v-if="!history.services.length"
                        class="text-sm text-muted-foreground"
                    >
                        No services were ordered or performed.
                    </p>
                    <ul v-else class="divide-y rounded-lg border">
                        <li
                            v-for="(service, index) in history.services"
                            :key="index"
                            class="grid gap-1 p-3 text-sm"
                        >
                            <div
                                class="flex flex-wrap items-baseline justify-between gap-2"
                            >
                                <span class="font-medium">{{
                                    service.name
                                }}</span>
                                <StatusBadge
                                    v-if="
                                        changeLabel(
                                            service.changeState,
                                            service.source,
                                        )
                                    "
                                    status="ca_change"
                                    tone="accent"
                                    :label="
                                        changeLabel(
                                            service.changeState,
                                            service.source,
                                        )
                                    "
                                    data-testid="service-change-label"
                                />
                            </div>
                            <div class="text-xs text-muted-foreground">
                                <template
                                    v-if="service.quantityOrdered !== null"
                                    >Ordered {{ service.quantityOrdered }}
                                    {{ service.unit }} · </template
                                ><template v-else
                                    >Not ordered by a doctor · </template
                                >Performed
                                {{ text(service.quantityPerformed) }}
                                {{ service.unit }} ·
                                {{ statusLabel(service.disposition) }}
                                <template v-if="service.performedAt">
                                    · {{ service.performedAt }}
                                </template>
                            </div>
                            <div
                                v-if="
                                    service.finalInstruction ??
                                    service.instruction
                                "
                                class="text-xs text-muted-foreground"
                            >
                                {{
                                    service.finalInstruction ??
                                    service.instruction
                                }}
                            </div>
                        </li>
                    </ul>
                </div>

                <div
                    v-if="show('documents')"
                    data-testid="history-documents"
                    class="mb-5"
                >
                    <h2 class="mb-2 text-sm font-semibold">Documents</h2>
                    <!-- Page review 25 (owner, 8 Dec 2026, C): the newest MC with its days and dates; opening this page
                         is audited as an MC view on the server. -->
                    <div
                        v-if="mc"
                        class="mb-3 rounded-2xl border border-dashed border-border p-4 text-sm sm:max-w-md"
                        data-testid="history-mc"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[12.5px] text-muted-foreground"
                                >Medical certificate</span
                            >
                            <StatusBadge
                                :status="mc.status"
                                :label="
                                    mc.status === 'void'
                                        ? 'Void'
                                        : mc.status === 'replaced'
                                          ? 'Replaced'
                                          : 'Issued'
                                "
                                :tone="
                                    mc.status === 'void'
                                        ? 'danger'
                                        : mc.status === 'replaced'
                                          ? 'neutral'
                                          : 'success'
                                "
                            />
                        </div>
                        <p
                            class="mt-1 text-[15px] font-semibold"
                            :class="mc.status === 'void' ? 'line-through' : ''"
                        >
                            {{ mc.days }} {{ mc.days === 1 ? 'day' : 'days' }}
                            off work
                        </p>
                        <p
                            class="text-[12.5px] break-words text-muted-foreground"
                        >
                            {{ mcDates }} · {{ mc.number }}
                        </p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <!-- The print copy is a plain page, not an Inertia page, so it opens in its own tab. -->
                            <Button
                                v-if="mc.printUrl"
                                as-child
                                variant="outline"
                                class="max-sm:h-11"
                                ><a
                                    :href="mc.printUrl"
                                    target="_blank"
                                    rel="noopener"
                                    >Print MC<span class="sr-only">
                                        (opens in a new tab)</span
                                    ></a
                                ></Button
                            >
                            <ActionLink
                                :href="mc.listUrl"
                                variant="ghost"
                                class="max-sm:h-11"
                                >All MCs of this visit</ActionLink
                            >
                        </div>
                    </div>
                    <ActionLink
                        v-else-if="canOpenMc"
                        :href="`/visits/${history.visit.visitNumber}/medical-certificates`"
                        variant="ghost"
                        class="-ml-2"
                        >Medical certificates of this visit</ActionLink
                    >
                    <p
                        v-if="
                            !history.financial?.printUrl &&
                            !history.financial?.payments.some(
                                (p) => p.printUrl,
                            ) &&
                            (history.financial?.panelNoInvoicePrint ||
                                !canOpenMc)
                        "
                        class="text-sm text-muted-foreground"
                    >
                        {{
                            history.financial?.panelNoInvoicePrint
                                ? 'Panel patient: no invoice is printed. A receipt prints only for cash the patient paid.'
                                : 'No printable documents for your access.'
                        }}
                    </p>
                    <ul v-else class="grid gap-1 text-sm">
                        <li v-if="history.financial?.printUrl">
                            <IssuePrintButton
                                :url="issueUrl(history.financial.printUrl)"
                                :label="`Print invoice ${history.financial.invoiceNumber}`"
                                variant="ghost"
                                return-to="history"
                            />
                        </li>
                        <template
                            v-for="payment in history.financial?.payments ?? []"
                            :key="payment.receiptNumber"
                        >
                            <li v-if="payment.printUrl">
                                <IssuePrintButton
                                    :url="issueUrl(payment.printUrl)"
                                    :label="`Print receipt ${payment.receiptNumber}`"
                                    variant="ghost"
                                    return-to="history"
                                />
                            </li>
                        </template>
                    </ul>
                </div>
                <div
                    v-if="show('bill') && history.canSeeFinancial"
                    class="flex flex-col gap-4"
                    data-testid="history-financial"
                >
                    <h2 class="text-sm font-semibold">Bill</h2>
                    <section
                        v-if="history.financial"
                        class="rounded-2xl bg-muted/50 p-4 text-sm"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <h2
                                class="text-[13px] font-semibold text-muted-foreground"
                            >
                                Invoice {{ history.financial.invoiceNumber }}
                            </h2>
                            <span
                                class="text-xs text-muted-foreground capitalize"
                                >{{ history.financial.status }}</span
                            >
                        </div>
                        <ul
                            v-if="history.financial.lines.length"
                            class="mt-2 divide-y"
                        >
                            <li
                                v-for="(line, index) in history.financial.lines"
                                :key="index"
                                class="flex items-baseline justify-between gap-2 py-1.5"
                            >
                                <span class="min-w-0 break-words">
                                    {{ line.name }}
                                    <span class="text-xs text-muted-foreground"
                                        >{{ line.quantity }} ×
                                        {{ myr(line.unitPriceSen) }}</span
                                    >
                                </span>
                                <span class="tabular-nums">{{
                                    myr(line.totalSen)
                                }}</span>
                            </li>
                        </ul>
                        <p v-else class="mt-2 text-xs text-muted-foreground">
                            Totals only for your access.
                        </p>
                        <dl
                            class="mt-3 grid grid-cols-[1fr_auto] gap-x-3 gap-y-1"
                        >
                            <template
                                v-for="[label, amount] in totals"
                                :key="label"
                            >
                                <dt class="text-muted-foreground">
                                    {{ label }}
                                </dt>
                                <dd class="tabular-nums">{{ myr(amount) }}</dd>
                            </template>
                            <dt class="font-semibold">Due now</dt>
                            <dd class="font-semibold tabular-nums">
                                {{ myr(history.financial.state.due_now) }}
                            </dd>
                        </dl>
                        <div
                            v-if="history.financial.payments.length"
                            class="mt-3 border-t pt-2"
                        >
                            <div
                                class="mb-1 text-[13px] font-semibold text-muted-foreground"
                            >
                                Payments
                            </div>
                            <ul class="grid gap-1">
                                <li
                                    v-for="payment in history.financial
                                        .payments"
                                    :key="payment.receiptNumber"
                                    class="flex justify-between gap-2"
                                >
                                    <span
                                        >{{ payment.method }} ·
                                        {{ payment.receiptNumber }}</span
                                    >
                                    <span class="tabular-nums">{{
                                        myr(payment.amountSen)
                                    }}</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                    <section v-else class="text-sm text-muted-foreground">
                        No invoice was issued for this visit.
                    </section>
                </div>
            </section>
        </div>
    </main>
</template>
