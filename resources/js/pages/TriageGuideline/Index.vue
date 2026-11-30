<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';

// TRI-1b: the triage guideline settings (Director, HR Manager). One person enters a version from the signed paper
// copy; someone else checks it and approves it. KPOne ships no clinical list. Wording and limits only.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Clinic Management', href: '/clinic-management' },
            { title: 'Triage guideline', href: '/triage-guideline' },
        ],
    },
});

type Limit = {
    reading: string;
    age_band: 'adult' | 'child';
    direction: 'very_low' | 'very_high';
    limit_value: string;
    zone: 'yellow' | 'red';
};
type Detail = {
    id: number;
    versionNumber: number;
    lockVersion: number;
    childAgeLimitYears: number;
    approvingDoctorName: string;
    doctorSignedOn: string;
    enteredBy: string;
    enteredByYou: boolean;
    redFlags: string[];
    yellowSigns: string[];
    limits: Limit[];
};
const props = defineProps<{
    inForce: Detail | null;
    draft: Detail | null;
    history: Array<{
        id: number;
        versionNumber: number;
        status: 'draft' | 'approved' | 'replaced' | 'discarded';
        enteredBy: string;
        enteredAt: string;
        approvedBy: string | null;
        approvedAt: string | null;
    }>;
    readings: string[];
    // CL3: a replaced or discarded version opened from the Versions list (?version=id), read only.
    selected: (Detail & { status: string }) | null;
}>();

const READING_LABELS: Record<string, string> = {
    systolic_bp: 'Systolic BP (mmHg)',
    diastolic_bp: 'Diastolic BP (mmHg)',
    pulse_bpm: 'Pulse (bpm)',
    temperature_celsius: 'Temperature (°C)',
    spo2_percent: 'SpO2 (%)',
    weight_kg: 'Weight (kg)',
    height_cm: 'Height (cm)',
};
// Very low red sits furthest from normal, then very low yellow, very high yellow, very high red.
const COLUMNS = [
    { direction: 'very_low', zone: 'red', label: 'Very low · red' },
    { direction: 'very_low', zone: 'yellow', label: 'Very low · yellow' },
    { direction: 'very_high', zone: 'yellow', label: 'Very high · yellow' },
    { direction: 'very_high', zone: 'red', label: 'Very high · red' },
] as const;
// Phone cards: the red limits first, then the yellow ones, each low then high.
const CARD_COLUMNS = [
    { direction: 'very_low', zone: 'red', label: 'Red · very low' },
    { direction: 'very_high', zone: 'red', label: 'Red · very high' },
    { direction: 'very_low', zone: 'yellow', label: 'Yellow · very low' },
    { direction: 'very_high', zone: 'yellow', label: 'Yellow · very high' },
] as const;
const BANDS = [
    { value: 'adult', label: 'Adults' },
    { value: 'child', label: 'Children' },
] as const;
const key = (band: string, reading: string, direction: string, zone: string) =>
    `${band}|${reading}|${direction}|${zone}`;
const limitText = (
    limits: Limit[],
    band: string,
    reading: string,
    direction: string,
    zone: string,
) =>
    limits.find(
        (l) =>
            l.age_band === band &&
            l.reading === reading &&
            l.direction === direction &&
            l.zone === zone,
    )?.limit_value ?? '';
const statusTone = (status: string) =>
    ({
        approved: 'success',
        draft: 'warning',
        replaced: 'neutral',
        discarded: 'neutral',
    })[status] as 'success' | 'warning' | 'neutral';
const statusLabel = (status: string) =>
    ({
        approved: 'In force',
        draft: 'Waiting for approval',
        replaced: 'Replaced',
        discarded: 'Discarded',
    })[status] ?? status;

// CL3 (owner, 29 Nov 2026): what the draft changes from the version in force, worked out from the two versions already on
// the page. Read only; it shows what the checker should compare against the signed paper copy.
const changes = computed(() => {
    const from = props.inForce;
    const to = props.draft;

    if (!from || !to) {
        return null;
    }

    const out: string[] = [];

    if (from.childAgeLimitYears !== to.childAgeLimitYears) {
        out.push(
            `Child means under: ${from.childAgeLimitYears} → ${to.childAgeLimitYears} years`,
        );
    }

    const lists = [
        ['red flag', from.redFlags, to.redFlags],
        ['yellow sign', from.yellowSigns, to.yellowSigns],
    ] as const;

    for (const [label, before, after] of lists) {
        after
            .filter((item) => !before.includes(item))
            .forEach((item) => out.push(`New ${label}: ${item}`));
        before
            .filter((item) => !after.includes(item))
            .forEach((item) => out.push(`Removed ${label}: ${item}`));
    }

    for (const band of BANDS) {
        for (const reading of props.readings) {
            for (const c of COLUMNS) {
                const was = limitText(
                    from.limits,
                    band.value,
                    reading,
                    c.direction,
                    c.zone,
                );
                const now = limitText(
                    to.limits,
                    band.value,
                    reading,
                    c.direction,
                    c.zone,
                );

                if (was !== now) {
                    out.push(
                        `${band.label} · ${READING_LABELS[reading] ?? reading} · ${c.label}: ${was || 'no limit'} → ${now || 'no limit'}`,
                    );
                }
            }
        }
    }

    return out;
});
// CL3 (Daniel): a limit in the waiting version that differs from the version in force is marked "changed".
const isChanged = (
    detail: Detail,
    band: string,
    reading: string,
    direction: string,
    zone: string,
) =>
    detail === props.draft &&
    props.inForce !== null &&
    limitText(props.inForce.limits, band, reading, direction, zone) !==
        limitText(detail.limits, band, reading, direction, zone);
// CL3 (Daniel): on a phone, a reading with no limit at all is not listed, unless the waiting version changed it.
const showCardRow = (detail: Detail, band: string, reading: string) =>
    COLUMNS.some(
        (c) =>
            limitText(detail.limits, band, reading, c.direction, c.zone) !==
                '' || isChanged(detail, band, reading, c.direction, c.zone),
    );
// CL3: the two-person rule beside the versions, from the history the page already has.
const inForceRow = computed(() =>
    props.inForce
        ? (props.history.find((v) => v.id === props.inForce?.id) ?? null)
        : null,
);

const emptyLimits = () =>
    Object.fromEntries(
        BANDS.flatMap((b) =>
            props.readings.flatMap((r) =>
                COLUMNS.map((c) => [key(b.value, r, c.direction, c.zone), '']),
            ),
        ),
    ) as Record<string, string>;
const entry = useForm({
    child_age_limit_years: '12',
    approving_doctor_name: '',
    doctor_signed_on: '',
    red_flags: [''] as string[],
    yellow_signs: [] as string[],
    limits: emptyLimits(),
    idempotency_key: crypto.randomUUID(),
});
const startFromInForce = () => {
    const v = props.inForce;

    if (!v) {
        return;
    }

    entry.child_age_limit_years = String(v.childAgeLimitYears);
    entry.red_flags = [...v.redFlags];
    entry.yellow_signs = [...v.yellowSigns];
    const limits = emptyLimits();

    for (const l of v.limits) {
        limits[key(l.age_band, l.reading, l.direction, l.zone)] = l.limit_value;
    }

    entry.limits = limits;
};
const submitEntry = () => {
    entry
        .transform((data) => ({
            child_age_limit_years: data.child_age_limit_years,
            approving_doctor_name: data.approving_doctor_name,
            doctor_signed_on: data.doctor_signed_on,
            red_flags: data.red_flags.map((s) => s.trim()).filter(Boolean),
            yellow_signs: data.yellow_signs
                .map((s) => s.trim())
                .filter(Boolean),
            thresholds: Object.entries(data.limits)
                .filter(([, value]) => value.trim() !== '')
                .map(([k, value]) => {
                    const [age_band, reading, direction, zone] = k.split('|');

                    return {
                        reading,
                        age_band,
                        direction,
                        limit_value: value.trim(),
                        zone,
                    };
                }),
            idempotency_key: data.idempotency_key,
        }))
        .post('/triage-guideline', {
            preserveScroll: true,
            onSuccess: () => {
                entry.reset();
                entry.idempotency_key = crypto.randomUUID();
            },
        });
};
const approval = useForm({
    lock_version: props.draft?.lockVersion ?? 0,
    matches_signed_copy: false,
    idempotency_key: crypto.randomUUID(),
});
const discard = useForm({
    lock_version: props.draft?.lockVersion ?? 0,
    idempotency_key: crypto.randomUUID(),
});
watch(
    () => props.draft?.lockVersion,
    (lockVersion) => {
        approval.lock_version = lockVersion ?? 0;
        discard.lock_version = lockVersion ?? 0;
    },
);
const approveDraft = () =>
    props.draft &&
    approval.post(`/triage-guideline/${props.draft.id}/approve`, {
        preserveScroll: true,
        onSuccess: () => {
            approval.reset();
            approval.idempotency_key = crypto.randomUUID();
        },
    });
const discardDraft = () =>
    props.draft &&
    discard.post(`/triage-guideline/${props.draft.id}/discard`, {
        preserveScroll: true,
        onSuccess: () => {
            discard.idempotency_key = crypto.randomUUID();
        },
    });
const entryErrors = computed(() => entry.errors as Record<string, string>);
const firstError = (prefix: string) =>
    Object.entries(entryErrors.value).find(
        ([k]) => k === prefix || k.startsWith(`${prefix}.`),
    )?.[1];
</script>

<template>
    <Head title="Triage guideline" />
    <main
        class="mx-auto flex w-full max-w-[1600px] flex-1 flex-col gap-6 px-4 pt-5 pb-28 sm:px-6 lg:px-8 lg:pt-6"
    >
        <PageHeader
            title="Triage guideline"
            description="Red flags, yellow signs and limits from the doctor's signed guideline. One person enters a version; someone else checks it against the signed copy and approves it."
        >
            <template #actions>
                <Button
                    as-child
                    variant="outline"
                    size="sm"
                    class="max-lg:h-11"
                >
                    <Link href="/clinic-management"
                        >Back to Clinic Management</Link
                    >
                </Button>
            </template>
        </PageHeader>

        <div class="grid items-start gap-5 xl:grid-cols-[260px_minmax(0,1fr)]">
            <aside
                aria-label="Versions"
                class="flex flex-col gap-3 xl:sticky xl:top-4"
            >
                <section
                    class="rounded-[14px] border bg-card p-4 shadow-card sm:p-5"
                    aria-labelledby="history-heading"
                >
                    <h2 id="history-heading" class="text-[15px] font-semibold">
                        Versions
                    </h2>
                    <p
                        v-if="history.length === 0"
                        class="mt-2 text-sm text-muted-foreground"
                    >
                        No version entered yet.
                    </p>
                    <ul v-else class="mt-2 divide-y text-sm">
                        <li
                            v-for="v in history"
                            :key="v.id"
                            class="grid gap-1 py-2.5"
                        >
                            <span
                                class="flex flex-wrap items-center justify-between gap-2"
                                ><Link
                                    v-if="
                                        v.status === 'replaced' ||
                                        v.status === 'discarded'
                                    "
                                    :href="
                                        selected?.id === v.id
                                            ? '/triage-guideline'
                                            : `/triage-guideline?version=${v.id}`
                                    "
                                    preserve-scroll
                                    :aria-current="
                                        selected?.id === v.id
                                            ? 'true'
                                            : undefined
                                    "
                                    class="font-medium text-link underline"
                                    >Version {{ v.versionNumber }}</Link
                                ><span v-else class="font-medium"
                                    >Version {{ v.versionNumber }}</span
                                ><StatusBadge
                                    :status="v.status"
                                    :tone="statusTone(v.status)"
                                    :label="statusLabel(v.status)"
                            /></span>
                            <span class="text-[12.5px] text-muted-foreground"
                                >Entered by {{ v.enteredBy }},
                                {{ v.enteredAt }}</span
                            >
                            <span
                                v-if="v.approvedBy"
                                class="text-[12.5px] text-muted-foreground"
                                >Approved by {{ v.approvedBy }},
                                {{ v.approvedAt }}</span
                            >
                        </li>
                    </ul>
                    <Button
                        as-child
                        variant="outline"
                        class="mt-3 h-11 w-full lg:h-9"
                    >
                        <a href="#enter-heading">Enter a new version</a>
                    </Button>
                </section>
            </aside>
            <div
                class="grid min-w-0 gap-6 xl:grid-cols-[minmax(0,1fr)_260px] xl:items-start"
            >
                <div class="flex min-w-0 flex-col gap-6">
                    <template
                        v-for="section in [
                            {
                                title: 'Version in force',
                                detail: inForce,
                                empty: 'No version is approved yet, so triage records readings only and suggests no zone.',
                            },
                            {
                                id: 'draft',
                                title: 'Waiting for approval',
                                detail: draft,
                                empty: null,
                            },
                            {
                                id: 'selected',
                                title: selected
                                    ? statusLabel(selected.status)
                                    : '',
                                detail: selected,
                                empty: null,
                            },
                        ]"
                        :key="section.title"
                    >
                        <section
                            v-if="section.detail || section.empty"
                            class="rounded-[14px] border bg-card p-4 shadow-card sm:p-5"
                            :class="
                                section.id === 'draft'
                                    ? 'max-xl:order-first'
                                    : ''
                            "
                            :aria-labelledby="`heading-${section.id}`"
                        >
                            <h2
                                :id="`heading-${section.id}`"
                                class="flex flex-wrap items-center gap-2 text-[17px] font-semibold"
                            >
                                {{ section.title }}
                                <span
                                    v-if="section.detail"
                                    class="text-sm font-normal text-muted-foreground"
                                    >Version
                                    {{ section.detail.versionNumber }}</span
                                >
                            </h2>
                            <p
                                v-if="!section.detail"
                                class="mt-2 text-sm text-muted-foreground"
                            >
                                {{ section.empty }}
                            </p>
                            <template v-else>
                                <dl
                                    class="mt-4 grid gap-x-6 gap-y-3 rounded-lg bg-card-quiet p-3 text-sm sm:grid-cols-2 lg:grid-cols-4"
                                >
                                    <div>
                                        <dt
                                            class="text-xs text-muted-foreground"
                                        >
                                            Signed by
                                        </dt>
                                        <dd>
                                            {{
                                                section.detail
                                                    .approvingDoctorName
                                            }}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt
                                            class="text-xs text-muted-foreground"
                                        >
                                            Signed on
                                        </dt>
                                        <dd>
                                            {{ section.detail.doctorSignedOn }}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt
                                            class="text-xs text-muted-foreground"
                                        >
                                            Child means under
                                        </dt>
                                        <dd>
                                            {{
                                                section.detail
                                                    .childAgeLimitYears
                                            }}
                                            years
                                        </dd>
                                    </div>
                                    <div>
                                        <dt
                                            class="text-xs text-muted-foreground"
                                        >
                                            Entered by
                                        </dt>
                                        <dd>{{ section.detail.enteredBy }}</dd>
                                    </div>
                                </dl>
                                <div
                                    v-if="section.detail === draft && changes"
                                    class="mt-4 rounded-lg border border-info/25 bg-info-wash px-3 py-2.5 text-sm"
                                    data-testid="guideline-changes"
                                >
                                    <h3 class="font-semibold text-info">
                                        Changes from version
                                        {{ inForce?.versionNumber }}
                                    </h3>
                                    <ul
                                        v-if="changes.length"
                                        class="mt-1 list-disc space-y-0.5 pl-5"
                                    >
                                        <li v-for="line in changes" :key="line">
                                            {{ line }}
                                        </li>
                                    </ul>
                                    <p v-else class="mt-1">
                                        No changes from version
                                        {{ inForce?.versionNumber }}.
                                    </p>
                                </div>
                                <div class="mt-4 grid gap-4 md:grid-cols-2">
                                    <div>
                                        <h3 class="text-[15px] font-semibold">
                                            Red flags
                                        </h3>
                                        <ul
                                            class="mt-2 flex flex-wrap gap-2 text-[13px]"
                                        >
                                            <li
                                                v-for="flag in section.detail
                                                    .redFlags"
                                                :key="flag"
                                                class="rounded-full bg-destructive/10 px-3 py-1 font-medium text-destructive"
                                            >
                                                {{ flag }}
                                            </li>
                                        </ul>
                                    </div>
                                    <div>
                                        <h3 class="text-[15px] font-semibold">
                                            Yellow signs
                                        </h3>
                                        <ul
                                            v-if="
                                                section.detail.yellowSigns
                                                    .length
                                            "
                                            class="mt-2 flex flex-wrap gap-2 text-[13px]"
                                        >
                                            <li
                                                v-for="sign in section.detail
                                                    .yellowSigns"
                                                :key="sign"
                                                class="rounded-full bg-warning/10 px-3 py-1 font-medium text-warning-strong"
                                            >
                                                {{ sign }}
                                            </li>
                                        </ul>
                                        <p
                                            v-else
                                            class="mt-1 text-sm text-muted-foreground"
                                        >
                                            None
                                        </p>
                                    </div>
                                </div>
                                <div
                                    v-for="band in BANDS"
                                    :key="`view-cards-${band.value}`"
                                    class="mt-4 space-y-2 md:hidden"
                                >
                                    <h3 class="text-[15px] font-semibold">
                                        {{ band.label }} · limits
                                    </h3>
                                    <template v-for="r in readings" :key="r">
                                        <dl
                                            v-if="
                                                showCardRow(
                                                    section.detail,
                                                    band.value,
                                                    r,
                                                )
                                            "
                                            class="rounded-lg border bg-card-quiet p-3 text-sm"
                                        >
                                            <dt class="font-medium">
                                                {{ READING_LABELS[r] }}
                                            </dt>
                                            <dd
                                                class="mt-1 grid grid-cols-2 gap-x-3 gap-y-1"
                                            >
                                                <span
                                                    v-for="c in CARD_COLUMNS"
                                                    :key="c.label"
                                                    class="rounded text-xs text-muted-foreground"
                                                    :class="
                                                        isChanged(
                                                            section.detail,
                                                            band.value,
                                                            r,
                                                            c.direction,
                                                            c.zone,
                                                        )
                                                            ? 'bg-info-wash px-1'
                                                            : ''
                                                    "
                                                    >{{ c.label }}:
                                                    <span
                                                        class="text-sm text-foreground tabular-nums"
                                                        >{{
                                                            limitText(
                                                                section.detail
                                                                    .limits,
                                                                band.value,
                                                                r,
                                                                c.direction,
                                                                c.zone,
                                                            ) || '—'
                                                        }}</span
                                                    ><span
                                                        v-if="
                                                            isChanged(
                                                                section.detail,
                                                                band.value,
                                                                r,
                                                                c.direction,
                                                                c.zone,
                                                            )
                                                        "
                                                        class="ml-1 font-medium text-info"
                                                        >changed</span
                                                    ></span
                                                >
                                            </dd>
                                        </dl>
                                    </template>
                                </div>
                                <div
                                    v-for="band in BANDS"
                                    :key="band.value"
                                    class="mt-4 hidden overflow-x-auto md:block md:[mask-image:linear-gradient(to_right,black_calc(100%-24px),transparent)] lg:[mask-image:none]"
                                >
                                    <table
                                        class="w-full min-w-[520px] overflow-hidden rounded-lg text-sm"
                                    >
                                        <caption
                                            class="mb-2 text-left text-[15px] font-semibold"
                                        >
                                            {{
                                                band.label
                                            }}
                                            · limits
                                        </caption>
                                        <thead
                                            class="border-y bg-card-quiet text-left text-[13px] text-muted-foreground"
                                        >
                                            <tr>
                                                <th
                                                    scope="col"
                                                    class="px-3 py-2 font-semibold"
                                                >
                                                    Reading
                                                </th>
                                                <th
                                                    v-for="c in COLUMNS"
                                                    :key="c.label"
                                                    scope="col"
                                                    class="px-3 py-2 text-right font-semibold"
                                                >
                                                    {{ c.label }}
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="r in readings"
                                                :key="r"
                                                class="border-b last:border-b-0"
                                            >
                                                <th
                                                    scope="row"
                                                    class="px-3 py-2.5 text-left font-normal"
                                                >
                                                    {{ READING_LABELS[r] }}
                                                </th>
                                                <td
                                                    v-for="c in COLUMNS"
                                                    :key="c.label"
                                                    class="px-3 py-2.5 text-right tabular-nums"
                                                    :class="
                                                        isChanged(
                                                            section.detail,
                                                            band.value,
                                                            r,
                                                            c.direction,
                                                            c.zone,
                                                        )
                                                            ? 'bg-info-wash'
                                                            : ''
                                                    "
                                                >
                                                    <span
                                                        v-if="
                                                            limitText(
                                                                section.detail
                                                                    .limits,
                                                                band.value,
                                                                r,
                                                                c.direction,
                                                                c.zone,
                                                            )
                                                        "
                                                        class="inline-block rounded-full px-2.5 py-0.5 text-[13px] font-medium"
                                                        :class="
                                                            c.zone === 'red'
                                                                ? 'bg-destructive/10 text-destructive'
                                                                : 'bg-warning/10 text-warning-strong'
                                                        "
                                                        >{{
                                                            limitText(
                                                                section.detail
                                                                    .limits,
                                                                band.value,
                                                                r,
                                                                c.direction,
                                                                c.zone,
                                                            )
                                                        }}</span
                                                    ><template v-else
                                                        >—</template
                                                    >
                                                    <span
                                                        v-if="
                                                            isChanged(
                                                                section.detail,
                                                                band.value,
                                                                r,
                                                                c.direction,
                                                                c.zone,
                                                            )
                                                        "
                                                        class="block text-xs font-medium text-info"
                                                        >changed</span
                                                    >
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <div
                                    v-if="section.detail === draft && draft"
                                    class="mt-5 border-t pt-4"
                                >
                                    <p
                                        v-if="draft.enteredByYou"
                                        role="status"
                                        class="text-sm text-muted-foreground"
                                    >
                                        You entered this version, so someone
                                        else must check it against the signed
                                        copy and approve it.
                                    </p>
                                    <form
                                        v-else
                                        class="space-y-3"
                                        @submit.prevent="approveDraft"
                                    >
                                        <label
                                            class="flex min-h-11 items-start gap-3 text-sm lg:min-h-0"
                                            ><input
                                                v-model="
                                                    approval.matches_signed_copy
                                                "
                                                type="checkbox"
                                                class="mt-0.5 size-4 accent-primary"
                                            />
                                            <span
                                                >I have checked every red flag,
                                                yellow sign and limit against
                                                the doctor's signed paper copy,
                                                and they match.</span
                                            ></label
                                        >
                                        <InputError
                                            :message="
                                                approval.errors
                                                    .matches_signed_copy ||
                                                approval.errors.lock_version
                                            "
                                        />
                                        <Button
                                            type="submit"
                                            class="h-auto min-h-11 py-2 text-left whitespace-normal lg:min-h-9"
                                            :disabled="
                                                approval.processing ||
                                                !approval.matches_signed_copy
                                            "
                                        >
                                            Approve version
                                            {{ draft.versionNumber }}: it
                                            becomes the guideline in force
                                        </Button>
                                    </form>
                                    <form
                                        class="mt-3"
                                        @submit.prevent="discardDraft"
                                    >
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            class="h-11 lg:h-9"
                                            :disabled="discard.processing"
                                            >Discard this draft</Button
                                        >
                                        <InputError
                                            :message="
                                                discard.errors.lock_version
                                            "
                                        />
                                    </form>
                                </div>
                            </template>
                        </section>
                    </template>
                </div>
                <aside aria-label="Two-person rule" class="flex flex-col gap-3">
                    <section
                        class="rounded-[14px] border bg-card p-4 text-sm shadow-card sm:p-5"
                        aria-labelledby="two-person-heading"
                        data-testid="guideline-two-person"
                    >
                        <h2
                            id="two-person-heading"
                            class="text-[15px] font-semibold"
                        >
                            Two-person rule
                        </h2>
                        <dl class="mt-2 divide-y">
                            <div v-if="inForceRow" class="grid gap-0.5 py-2">
                                <dt class="text-muted-foreground">
                                    Version
                                    {{ inForceRow.versionNumber }} entered by
                                </dt>
                                <dd class="font-medium">
                                    {{ inForceRow.enteredBy }}
                                </dd>
                            </div>
                            <div v-if="inForceRow" class="grid gap-0.5 py-2">
                                <dt class="text-muted-foreground">
                                    Approved by
                                </dt>
                                <dd class="font-medium">
                                    {{ inForceRow.approvedBy ?? '—' }}
                                </dd>
                            </div>
                            <div v-if="draft" class="grid gap-0.5 py-2">
                                <dt class="text-muted-foreground">
                                    Version {{ draft.versionNumber }} entered by
                                </dt>
                                <dd class="font-medium">
                                    {{ draft.enteredBy }}
                                </dd>
                            </div>
                        </dl>
                        <p class="mt-2 text-[12.5px] text-muted-foreground">
                            The person who entered a version can never approve
                            it. Approving replaces the version in force; every
                            version is kept.
                        </p>
                    </section>
                </aside>
                <section
                    class="rounded-[14px] border bg-card p-4 shadow-card sm:p-5 xl:col-span-2"
                    aria-labelledby="enter-heading"
                >
                    <h2 id="enter-heading" class="text-[17px] font-semibold">
                        Enter a new version
                    </h2>
                    <p v-if="draft" class="mt-2 text-sm text-muted-foreground">
                        Version {{ draft.versionNumber }} is waiting for
                        approval. Approve or discard it before entering another.
                    </p>
                    <form
                        v-else
                        class="mt-3 space-y-5"
                        novalidate
                        @submit.prevent="submitEntry"
                    >
                        <p class="text-sm text-muted-foreground">
                            Type it from the signed paper copy. A limit counts
                            at or past its value. The yellow limit must be
                            nearer normal than the red one; leave a box blank
                            for no limit.
                            <button
                                v-if="inForce"
                                type="button"
                                class="font-medium text-link underline"
                                @click="startFromInForce"
                            >
                                Start from version {{ inForce.versionNumber }}
                            </button>
                        </p>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div class="grid gap-1.5">
                                <label
                                    for="tg-doctor"
                                    class="text-[13px] font-medium"
                                    >Signing doctor</label
                                >
                                <input
                                    id="tg-doctor"
                                    v-model="entry.approving_doctor_name"
                                    class="h-11 rounded-md border border-input bg-field-fill px-3 text-sm lg:h-9"
                                />
                                <InputError
                                    :message="
                                        entry.errors.approving_doctor_name
                                    "
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <label
                                    for="tg-signed"
                                    class="text-[13px] font-medium"
                                    >Signed on</label
                                >
                                <DateField
                                    id="tg-signed"
                                    v-model="entry.doctor_signed_on"
                                    calendar-label="Choose the signature date"
                                />
                                <InputError
                                    :message="entry.errors.doctor_signed_on"
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <label
                                    for="tg-child"
                                    class="text-[13px] font-medium"
                                    >Child means under (years)</label
                                >
                                <input
                                    id="tg-child"
                                    v-model="entry.child_age_limit_years"
                                    inputmode="numeric"
                                    class="h-11 rounded-md border border-input bg-field-fill px-3 text-sm lg:h-9"
                                />
                                <InputError
                                    :message="
                                        entry.errors.child_age_limit_years
                                    "
                                />
                            </div>
                        </div>
                        <div class="grid gap-4 md:grid-cols-2">
                            <fieldset
                                v-for="list in [
                                    {
                                        field: 'red_flags',
                                        title: 'Red flags (1 to 12)',
                                        min: 1,
                                    },
                                    {
                                        field: 'yellow_signs',
                                        title: 'Yellow signs (up to 12)',
                                        min: 0,
                                    },
                                ] as const"
                                :key="list.field"
                                class="space-y-2"
                            >
                                <legend class="text-[13px] font-semibold">
                                    {{ list.title }}
                                </legend>
                                <div
                                    v-for="(_, i) in entry[list.field]"
                                    :key="i"
                                    class="flex gap-2"
                                >
                                    <input
                                        v-model="entry[list.field][i]"
                                        :aria-label="`${list.field === 'red_flags' ? 'Red flag' : 'Yellow sign'} ${i + 1}`"
                                        class="h-11 min-w-0 flex-1 rounded-md border border-input bg-field-fill px-3 text-sm lg:h-9"
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        class="h-11 shrink-0 lg:h-9"
                                        :disabled="
                                            entry[list.field].length <= list.min
                                        "
                                        :aria-label="`Remove ${list.field === 'red_flags' ? 'red flag' : 'yellow sign'} ${i + 1}`"
                                        @click="entry[list.field].splice(i, 1)"
                                        >Remove</Button
                                    >
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    class="h-11 lg:h-9"
                                    :disabled="entry[list.field].length >= 12"
                                    @click="entry[list.field].push('')"
                                    >Add
                                    {{
                                        list.field === 'red_flags'
                                            ? 'red flag'
                                            : 'yellow sign'
                                    }}</Button
                                >
                                <InputError :message="firstError(list.field)" />
                            </fieldset>
                        </div>
                        <!-- Below 768 px each reading is a stacked card (Lead UI/UX Designer, 20 Nov). -->
                        <div
                            v-for="band in BANDS"
                            :key="`cards-${band.value}`"
                            class="space-y-2 md:hidden"
                        >
                            <h3 class="text-[15px] font-semibold">
                                {{ band.label }} · limits
                            </h3>
                            <fieldset
                                v-for="r in readings"
                                :key="r"
                                class="rounded-lg border bg-card-quiet p-3"
                            >
                                <legend class="px-1 text-sm">
                                    {{ READING_LABELS[r] }}
                                </legend>
                                <div class="grid grid-cols-2 gap-2">
                                    <label
                                        v-for="c in CARD_COLUMNS"
                                        :key="c.label"
                                        class="grid gap-1 text-xs text-muted-foreground"
                                        >{{ c.label }}
                                        <input
                                            v-model="
                                                entry.limits[
                                                    key(
                                                        band.value,
                                                        r,
                                                        c.direction,
                                                        c.zone,
                                                    )
                                                ]
                                            "
                                            inputmode="decimal"
                                            class="h-11 w-full min-w-0 rounded-md border border-input bg-field-fill px-2 text-right text-sm text-foreground tabular-nums"
                                    /></label>
                                </div>
                            </fieldset>
                        </div>
                        <div
                            v-for="band in BANDS"
                            :key="band.value"
                            class="hidden overflow-x-auto md:block md:[mask-image:linear-gradient(to_right,black_calc(100%-24px),transparent)] lg:[mask-image:none]"
                        >
                            <table
                                class="w-full min-w-[620px] overflow-hidden rounded-lg text-sm"
                            >
                                <caption
                                    class="mb-2 text-left text-[15px] font-semibold"
                                >
                                    {{
                                        band.label
                                    }}
                                    · limits
                                </caption>
                                <thead
                                    class="border-y bg-card-quiet text-left text-[13px] text-muted-foreground"
                                >
                                    <tr>
                                        <th
                                            scope="col"
                                            class="px-3 py-2 font-semibold"
                                        >
                                            Reading
                                        </th>
                                        <th
                                            v-for="c in COLUMNS"
                                            :key="c.label"
                                            scope="col"
                                            class="px-3 py-2 font-semibold"
                                        >
                                            {{ c.label }}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="r in readings"
                                        :key="r"
                                        class="border-b last:border-b-0"
                                    >
                                        <th
                                            scope="row"
                                            class="px-3 py-1.5 text-left font-normal"
                                        >
                                            {{ READING_LABELS[r] }}
                                        </th>
                                        <td
                                            v-for="c in COLUMNS"
                                            :key="c.label"
                                            class="px-3 py-1.5"
                                        >
                                            <input
                                                v-model="
                                                    entry.limits[
                                                        key(
                                                            band.value,
                                                            r,
                                                            c.direction,
                                                            c.zone,
                                                        )
                                                    ]
                                                "
                                                inputmode="decimal"
                                                :aria-label="`${band.label}, ${READING_LABELS[r]}, ${c.label}`"
                                                class="h-11 w-full min-w-20 rounded-md border border-input bg-field-fill px-2 text-right text-sm tabular-nums lg:h-9"
                                            />
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <InputError
                            :message="
                                firstError('thresholds') ||
                                entry.errors.idempotency_key
                            "
                        />
                        <Button
                            type="submit"
                            class="h-11 lg:h-9"
                            :disabled="entry.processing"
                        >
                            {{
                                entry.processing
                                    ? 'Saving…'
                                    : 'Enter version for approval'
                            }}
                        </Button>
                    </form>
                </section>
            </div>
        </div>
    </main>
</template>
