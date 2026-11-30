<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import IssuePrintButton from '@/components/billing/IssuePrintButton.vue';
import { ActionLink } from '@/components/ui/action-link';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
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
const tabs = computed(() => [
    { value: 'all', label: 'All' },
    { value: 'consultation', label: 'Consultation' },
    { value: 'items', label: `Items ${props.history.medicines.length}` },
    { value: 'services', label: `Services ${props.history.services.length}` },
    { value: 'documents', label: 'Documents' },
]);
const show = (name: 'consultation' | 'items' | 'services' | 'documents') =>
    tab.value === 'all' || tab.value === name;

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
        <!-- CL3 (demo VisitHistory): back link above; title, status, subline and the page's actions in one row. -->
        <div class="flex">
            <BackLink
                :href="history.links.back"
                :label="history.links.backLabel"
            />
        </div>
        <header class="flex flex-wrap items-center gap-x-3 gap-y-2">
            <h1
                class="text-[26px] leading-tight font-semibold tracking-[-0.02em]"
            >
                Completed visit
                <span class="whitespace-nowrap">{{
                    history.visit.visitNumber
                }}</span>
            </h1>
            <span
                class="min-w-0 text-[13px] break-words text-muted-foreground"
                data-testid="history-subline"
                >{{ history.visit.branch }} · {{ history.patient.name }}</span
            >
            <StatusBadge
                status="completed"
                label="Completed · read only"
                tone="neutral"
            />
            <div
                class="flex w-full flex-wrap items-center gap-2 text-sm lg:ml-auto lg:w-auto lg:justify-end"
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
                    class="max-sm:h-11"
                    >Medical certificates</ActionLink
                >
                <ActionLink
                    v-if="history.links.consultation"
                    :href="history.links.consultation"
                    variant="outline"
                    class="max-sm:h-11"
                    >Consultation notes</ActionLink
                >
                <ActionLink
                    v-if="history.links.billing"
                    :href="history.links.billing"
                    variant="outline"
                    class="max-sm:h-11"
                    >Open billing</ActionLink
                >
                <ActionLink
                    v-if="history.links.billView"
                    :href="history.links.billView"
                    variant="outline"
                    class="max-sm:h-11"
                    data-testid="history-view-bill"
                    >View bill</ActionLink
                >
            </div>
        </header>

        <div
            class="grid gap-4 lg:grid-cols-[minmax(0,280px)_minmax(0,1fr)_minmax(0,300px)] xl:grid-cols-[minmax(0,260px)_minmax(0,1fr)_minmax(0,330px)]"
        >
            <aside class="flex flex-col gap-4" data-testid="history-patient">
                <section class="rounded-xl border bg-card p-4 text-sm">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-semibold break-words">
                                {{ history.patient.name }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ history.patient.patientNumber }}
                                <template v-if="history.patient.age">
                                    · {{ history.patient.age }}
                                </template>
                                <template v-if="history.patient.sex">
                                    · {{ history.patient.sex }}
                                </template>
                            </div>
                        </div>
                        <ActionLink
                            v-if="history.patient.profileUrl"
                            :href="history.patient.profileUrl"
                            >View profile</ActionLink
                        >
                    </div>
                </section>
                <section class="rounded-xl border bg-card p-4 text-sm">
                    <h2
                        class="mb-2 text-[13px] font-semibold text-muted-foreground"
                    >
                        Visit
                    </h2>
                    <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1.5">
                        <dt class="text-muted-foreground">Branch</dt>
                        <dd>{{ history.visit.branch }}</dd>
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
            </aside>

            <section class="min-w-0 rounded-xl border bg-card p-4">
                <!-- CL3 (demo VisitHistory visit banner): the visit this page shows, from data the page has. -->
                <div
                    class="mb-3 flex flex-wrap items-center gap-3 rounded-[14px] bg-[radial-gradient(120%_160%_at_0%_0%,#5ac8fa_0%,#007aff_40%,#0062cc_100%)] px-5 py-4 text-white"
                    data-testid="history-banner"
                >
                    <div class="min-w-0 flex-1">
                        <p class="text-[12.5px] opacity-90">
                            {{ history.visit.visitNumber }} ·
                            <span class="capitalize">{{
                                history.visit.type
                            }}</span>
                            · {{ history.visit.branch }}
                        </p>
                        <p
                            class="text-[22px] font-semibold tracking-[-0.02em] break-words"
                        >
                            {{ text(history.visit.completedAt) }}
                        </p>
                    </div>
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full bg-white/20 px-3 py-1 text-[12px] font-semibold"
                        ><span
                            class="size-2 shrink-0 rounded-full bg-current"
                            aria-hidden="true"
                        />Completed</span
                    >
                </div>
                <OperationalTabs
                    v-model="tab"
                    :tabs="tabs"
                    label="Visit history content"
                    class="mb-3"
                />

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

                <div v-if="show('documents')" data-testid="history-documents">
                    <h2 class="mb-2 text-sm font-semibold">Documents</h2>
                    <p
                        v-if="
                            !history.financial?.printUrl &&
                            !history.financial?.payments.some((p) => p.printUrl)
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
            </section>

            <aside class="flex flex-col gap-4" data-testid="history-financial">
                <section
                    v-if="history.financial"
                    class="rounded-xl border bg-card p-4 text-sm"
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
                    <dl class="mt-3 grid grid-cols-[1fr_auto] gap-x-3 gap-y-1">
                        <template
                            v-for="[label, amount] in totals"
                            :key="label"
                        >
                            <dt class="text-muted-foreground">{{ label }}</dt>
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
                                v-for="payment in history.financial.payments"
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
                <section
                    v-else
                    class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
                >
                    {{
                        history.canSeeFinancial
                            ? 'No invoice was issued for this visit.'
                            : 'Billing details are not shown for your role.'
                    }}
                </section>
            </aside>
        </div>
    </main>
</template>
