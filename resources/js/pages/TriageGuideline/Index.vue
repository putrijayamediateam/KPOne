<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import SettingsFrame from '@/components/settings/SettingsFrame.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageFrame } from '@/components/ui/page-frame';

// TRI-1b: the triage guideline settings (Director, HR Manager). One person enters a version from the signed paper
// copy; someone else checks it and approves it. KPJaya ships no clinical list. Wording and limits only.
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
        approvingDoctorName: string;
        doctorSignedOn: string;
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
        approved:
            'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/15 dark:text-emerald-300',
        draft: 'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300',
    })[status] ??
    'bg-black/[0.06] text-[#3a3a3c] dark:bg-white/10 dark:text-zinc-300';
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
        // "160.00" is typed back as "160", like the guideline card shows it.
        limits[key(l.age_band, l.reading, l.direction, l.zone)] = String(
            Number(l.limit_value),
        );
    }

    entry.limits = limits;
};
// Owner pick B (23 Dec 2026): the entry starts from the version in force, changed boxes turn blue and the footer counts
// the changes; red flags and yellow signs are chips with × and + Add.
const showChildren = ref(false);
const newSign = ref({ red_flags: '', yellow_signs: '' });
const openEnter = () => {
    if (
        props.inForce &&
        !entry.isDirty &&
        entry.red_flags.filter(Boolean).length === 0
    ) {
        startFromInForce();
    }

    section.value = 'enter';
};
const addSign = (field: 'red_flags' | 'yellow_signs') => {
    const text = newSign.value[field].trim();

    if (text === '' || entry[field].length >= 12) {
        return;
    }

    entry[field] = [...entry[field].filter(Boolean), text];
    newSign.value[field] = '';
};
const entryChanged = (
    band: string,
    reading: string,
    direction: string,
    zone: string,
) => {
    if (props.inForce === null) {
        return false;
    }

    const now = (
        entry.limits[key(band, reading, direction, zone)] ?? ''
    ).trim();
    const was = limitText(props.inForce.limits, band, reading, direction, zone);

    return now === '' || was === '' ? now !== was : Number(now) !== Number(was);
};
const entryChangeCount = computed(() => {
    const from = props.inForce;

    if (!from) {
        return 0;
    }

    const limits = BANDS.flatMap((b) =>
        props.readings.flatMap((r) =>
            COLUMNS.filter((c) =>
                entryChanged(b.value, r, c.direction, c.zone),
            ),
        ),
    ).length;
    const list = (now: string[], was: string[]) => {
        const clean = now.map((x) => x.trim()).filter(Boolean);

        return (
            clean.filter((x) => !was.includes(x)).length +
            was.filter((x) => !clean.includes(x)).length
        );
    };

    return (
        limits +
        list(entry.red_flags, from.redFlags) +
        list(entry.yellow_signs, from.yellowSigns) +
        (String(from.childAgeLimitYears) !== entry.child_age_limit_years.trim()
            ? 1
            : 0)
    );
});
const limitBox =
    'h-9 w-[84px] rounded-[10px] border-0 !border-[1px] border-solid !border-[#c7c7cc] px-2.5 text-[13px] tabular-nums shadow-none dark:!border-white/20';
const fieldBox =
    'mt-1.5 h-10 w-full rounded-[10px] border-0 !border-[1px] border-solid !border-[#c7c7cc] !bg-white px-3 text-[14px] shadow-none dark:!border-white/20 dark:!bg-card';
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
                section.value = 'draft';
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
            section.value = 'force';
        },
    });
const discardDraft = () =>
    props.draft &&
    discard.post(`/triage-guideline/${props.draft.id}/discard`, {
        preserveScroll: true,
        onSuccess: () => {
            discard.idempotency_key = crypto.randomUUID();
            section.value = 'force';
        },
    });
const entryErrors = computed(() => entry.errors as Record<string, string>);
const firstError = (prefix: string) =>
    Object.entries(entryErrors.value).find(
        ([k]) => k === prefix || k.startsWith(`${prefix}.`),
    )?.[1];

// Page review (owner pick C, 9 Dec 2026): sections on the left, one at a time in the middle, the two-person rule on the
// right. Only the screen changed: the doctor's wording, the limits and the approval rule are as before.
type Section = 'force' | 'draft' | 'enter' | 'versions';
// Settings rebuild (22 Dec 2026): the prototype's Versions and Triage guideline cards; the waiting version, an
// older version and the entry form open as pop-ups. 'force' means no pop-up is open.
const section = ref<Section>(props.selected ? 'versions' : 'force');
const detailSections = computed(() => {
    if (section.value === 'force') {
        return [
            {
                id: undefined,
                title: 'Version in force',
                detail: props.inForce,
                empty: 'No version is approved yet, so triage records readings only and suggests no zone.',
            },
        ];
    }

    if (section.value === 'draft') {
        return [
            {
                id: 'draft',
                title: 'Waiting for approval',
                detail: props.draft,
                empty: 'No version is waiting for approval.',
            },
        ];
    }

    if (section.value === 'versions' && props.selected) {
        return [
            {
                id: 'selected',
                title: statusLabel(props.selected.status),
                detail: props.selected,
                empty: null,
            },
        ];
    }

    return [];
});
// A replaced or discarded version opens read only; clicking the open one again closes it. The others have no page.
const versionHref = (v: (typeof props.history)[number]) =>
    v.status === 'replaced' || v.status === 'discarded'
        ? props.selected?.id === v.id
            ? '/triage-guideline'
            : `/triage-guideline?version=${v.id}`
        : null;
const detailOpen = computed(
    () =>
        section.value === 'draft' ||
        (section.value === 'versions' && props.selected !== null),
);
const closeDetail = () => {
    if (section.value === 'versions' && props.selected) {
        router.get('/triage-guideline', {}, { preserveScroll: true });
    }

    section.value = 'force';
};
const openVersion = (v: (typeof props.history)[number]) => {
    if (v.status === 'draft') {
        section.value = 'draft';
    } else if (versionHref(v)) {
        router.get(versionHref(v)!, {}, { preserveScroll: true });
    }
};
// The prototype's Reading | Yellow | Red table: each zone joins its low and high limits ("Under 95", "38.00 or more").
const UNITS: Record<string, string> = {
    temperature_celsius: ' °C',
    spo2_percent: '%',
};
const SHORT_LABELS: Record<string, string> = {
    systolic_bp: 'Systolic BP',
    diastolic_bp: 'Diastolic BP',
    pulse_bpm: 'Pulse',
    temperature_celsius: 'Temperature',
    spo2_percent: 'SpO2',
    weight_kg: 'Weight',
    height_cm: 'Height',
};
const zoneLimits = (
    detail: Detail,
    band: string,
    reading: string,
    zone: 'yellow' | 'red',
) =>
    (['very_low', 'very_high'] as const)
        .map((direction) => {
            const value = limitText(
                detail.limits,
                band,
                reading,
                direction,
                zone,
            );
            const unit = UNITS[reading] ?? '';
            // "160.00" reads as "160", "39.50" as "39.5", like the prototype.
            const shown = value === '' ? '' : String(Number(value));

            return value === ''
                ? ''
                : direction === 'very_low'
                  ? `Under ${shown}${unit}`
                  : `${shown}${unit} or more`;
        })
        .filter(Boolean);
const limitRows = (detail: Detail, band: string) =>
    props.readings.filter(
        (r) =>
            zoneLimits(detail, band, r, 'yellow').length +
                zoneLimits(detail, band, r, 'red').length >
            0,
    );
const chipClass = (zone: 'yellow' | 'red') =>
    zone === 'red'
        ? 'bg-[#ffeceb] text-[#c7141f] dark:bg-red-500/15 dark:text-red-300'
        : 'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300';
const cardClass =
    'min-w-0 rounded-[18px] bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5';
const closeClass =
    'grid size-[34px] shrink-0 place-items-center rounded-full bg-black/[0.06] text-[18px] dark:bg-white/10';
</script>

<template>
    <Head title="Triage guideline" />
    <PageFrame width="default">
        <SettingsFrame current="triage" />

        <div
            class="grid min-w-0 items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]"
        >
            <section :class="cardClass" aria-labelledby="history-heading">
                <h2 id="history-heading" class="text-[15px] font-bold">
                    Versions
                </h2>
                <p class="mt-0.5 text-[12px] text-muted-foreground">
                    Only one version is in force. A new version needs the
                    signing doctor and a second person (two-person rule). The
                    person who entered a version can never approve it.
                </p>
                <Button
                    class="mt-3 min-h-11 lg:min-h-9"
                    data-testid="enter-version"
                    @click="openEnter"
                    >Enter a new version</Button
                >
                <p
                    v-if="draft"
                    class="mt-3 rounded-[12px] bg-[#fff4dc] px-3 py-2 text-[13px] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300"
                >
                    Version {{ draft.versionNumber }} is waiting for approval.
                    <button
                        type="button"
                        class="font-semibold underline"
                        @click="section = 'draft'"
                    >
                        Open it
                    </button>
                </p>
                <p
                    v-if="history.length === 0"
                    class="mt-3 text-sm text-muted-foreground"
                >
                    No version entered yet.
                </p>
                <div v-else class="mt-3 overflow-x-auto">
                    <table class="w-full text-[14px]">
                        <thead
                            class="border-b text-left text-[12px] text-[#6e6e73] dark:text-zinc-400"
                        >
                            <tr>
                                <th scope="col" class="px-2.5 py-2 font-medium">
                                    Version
                                </th>
                                <th scope="col" class="px-2.5 py-2 font-medium">
                                    Signing doctor
                                </th>
                                <th scope="col" class="px-2.5 py-2 font-medium">
                                    Signed on
                                </th>
                                <th scope="col" class="px-2.5 py-2 font-medium">
                                    Entered by
                                </th>
                                <th scope="col" class="px-2.5 py-2 font-medium">
                                    Status
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="v in history"
                                :key="v.id"
                                class="border-b last:border-b-0"
                                :class="[
                                    (v.status === 'draft' || versionHref(v)) &&
                                        'cursor-pointer hover:bg-muted/40',
                                    selected?.id === v.id && 'row-chosen',
                                ]"
                                @click="openVersion(v)"
                            >
                                <td class="px-2.5 py-3 font-bold">
                                    <Link
                                        v-if="
                                            v.status === 'replaced' ||
                                            v.status === 'discarded'
                                        "
                                        :href="
                                            versionHref(v) ??
                                            '/triage-guideline'
                                        "
                                        preserve-scroll
                                        :aria-current="
                                            selected?.id === v.id
                                                ? 'true'
                                                : undefined
                                        "
                                        class="underline-offset-2 hover:underline"
                                        @click.stop
                                        >v{{ v.versionNumber }}</Link
                                    ><template v-else
                                        >v{{ v.versionNumber }}</template
                                    >
                                </td>
                                <td class="px-2.5 py-3">
                                    {{ v.approvingDoctorName }}
                                </td>
                                <td class="px-2.5 py-3 whitespace-nowrap">
                                    {{ v.doctorSignedOn }}
                                </td>
                                <td class="px-2.5 py-3">
                                    {{ v.enteredBy }}
                                    <span
                                        v-if="v.approvedBy"
                                        class="block text-[12px] text-muted-foreground"
                                        >Approved by {{ v.approvedBy }}</span
                                    >
                                </td>
                                <td class="px-2.5 py-3">
                                    <span
                                        class="inline-flex rounded-full px-2 py-0.5 text-[12px] font-semibold whitespace-nowrap"
                                        :class="statusTone(v.status)"
                                        >{{ statusLabel(v.status) }}</span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section
                :class="cardClass"
                aria-labelledby="heading-force"
                data-testid="guideline-in-force"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="heading-force" class="text-[15px] font-bold">
                            Triage guideline
                        </h2>
                        <p
                            v-if="inForce"
                            class="mt-0.5 text-[12px] text-muted-foreground"
                        >
                            Version {{ inForce.versionNumber }} · signed by
                            {{ inForce.approvingDoctorName }} on
                            {{ inForce.doctorSignedOn }}
                        </p>
                    </div>
                    <Button
                        variant="outline"
                        class="min-h-11 shrink-0 lg:min-h-9"
                        @click="openEnter"
                        >Propose a change</Button
                    >
                </div>
                <p v-if="!inForce" class="mt-3 text-sm text-muted-foreground">
                    No version is approved yet, so triage records readings only
                    and suggests no zone.
                </p>
                <template v-else>
                    <template v-for="band in BANDS" :key="band.value">
                        <table
                            v-if="limitRows(inForce, band.value).length"
                            class="mt-3 w-full text-[14px]"
                        >
                            <caption
                                v-if="band.value === 'child'"
                                class="pb-1 text-left text-[12px] font-semibold text-muted-foreground"
                            >
                                Children under
                                {{
                                    inForce.childAgeLimitYears
                                }}
                            </caption>
                            <thead
                                class="border-b text-left text-[12px] text-[#6e6e73] dark:text-zinc-400"
                            >
                                <tr>
                                    <th
                                        scope="col"
                                        class="px-2.5 py-2 font-medium"
                                    >
                                        Reading
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-2.5 py-2 font-medium"
                                    >
                                        Yellow
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-2.5 py-2 font-medium"
                                    >
                                        Red
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="r in limitRows(inForce, band.value)"
                                    :key="r"
                                    class="border-b last:border-b-0"
                                >
                                    <th
                                        scope="row"
                                        class="px-2.5 py-3 text-left font-bold"
                                    >
                                        {{ SHORT_LABELS[r] ?? r }}
                                    </th>
                                    <td
                                        v-for="zone in [
                                            'yellow',
                                            'red',
                                        ] as const"
                                        :key="zone"
                                        class="px-2.5 py-3"
                                    >
                                        <span
                                            v-for="text in zoneLimits(
                                                inForce,
                                                band.value,
                                                r,
                                                zone,
                                            )"
                                            :key="text"
                                            class="mr-1 inline-flex rounded-full px-2 py-0.5 text-[12px] font-semibold whitespace-nowrap"
                                            :class="chipClass(zone)"
                                            >{{ text }}</span
                                        ><template
                                            v-if="
                                                !zoneLimits(
                                                    inForce,
                                                    band.value,
                                                    r,
                                                    zone,
                                                ).length
                                            "
                                            >—</template
                                        >
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </template>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <div>
                            <h3 class="text-[12px] font-semibold">Red flags</h3>
                            <ul class="mt-1.5 flex flex-wrap gap-1.5">
                                <li
                                    v-for="flag in inForce.redFlags"
                                    :key="flag"
                                    class="rounded-full px-2 py-0.5 text-[12px] font-semibold"
                                    :class="chipClass('red')"
                                >
                                    {{ flag }}
                                </li>
                            </ul>
                        </div>
                        <div>
                            <h3 class="text-[12px] font-semibold">
                                Yellow signs
                            </h3>
                            <ul
                                v-if="inForce.yellowSigns.length"
                                class="mt-1.5 flex flex-wrap gap-1.5"
                            >
                                <li
                                    v-for="sign in inForce.yellowSigns"
                                    :key="sign"
                                    class="rounded-full px-2 py-0.5 text-[12px] font-semibold"
                                    :class="chipClass('yellow')"
                                >
                                    {{ sign }}
                                </li>
                            </ul>
                            <p
                                v-else
                                class="mt-1 text-[13px] text-muted-foreground"
                            >
                                None
                            </p>
                        </div>
                    </div>
                    <p
                        class="mt-4 rounded-[12px] bg-black/[0.04] px-3 py-2.5 text-[13px] text-[#3a3a3c] dark:bg-white/[0.06] dark:text-zinc-300"
                        data-testid="guideline-two-person"
                    >
                        A zone goes down only after the reading is retaken and
                        within limits, never while a red flag is ticked. Red
                        alerts every resident doctor in the branch. Entered by
                        {{ inForce.enteredBy
                        }}<template v-if="inForceRow?.approvedBy"
                            >, approved by {{ inForceRow.approvedBy }}</template
                        >.
                    </p>
                </template>
            </section>
        </div>

        <Dialog
            :open="detailOpen"
            @update:open="(open) => !open && closeDetail()"
        >
            <DialogContent
                class="max-h-[92dvh] overflow-y-auto p-5 sm:max-w-[880px]"
                :show-close-button="false"
                data-testid="guideline-version-dialog"
            >
                <div class="flex items-start justify-between gap-2">
                    <DialogTitle as="h2" class="text-[19px] font-bold"
                        >Triage guideline version</DialogTitle
                    >
                    <button
                        type="button"
                        :class="closeClass"
                        aria-label="Close"
                        @click="closeDetail"
                    >
                        ×
                    </button>
                </div>
                <DialogDescription class="sr-only"
                    >A triage guideline version, read only unless it is waiting
                    for approval.</DialogDescription
                >
                <template
                    v-for="section in detailSections"
                    :key="section.title"
                >
                    <section
                        v-if="section.detail || section.empty"
                        class="min-w-0"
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
                                    <dt class="text-xs text-muted-foreground">
                                        Signed by
                                    </dt>
                                    <dd>
                                        {{ section.detail.approvingDoctorName }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted-foreground">
                                        Signed on
                                    </dt>
                                    <dd>
                                        {{ section.detail.doctorSignedOn }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted-foreground">
                                        Child means under
                                    </dt>
                                    <dd>
                                        {{ section.detail.childAgeLimitYears }}
                                        years
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted-foreground">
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
                                        v-if="section.detail.yellowSigns.length"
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
                                                ><template v-else>—</template>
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
                                    You entered this version, so someone else
                                    must check it against the signed copy and
                                    approve it.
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
                                            yellow sign and limit against the
                                            doctor's signed paper copy, and they
                                            match.</span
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
                                        {{ draft.versionNumber }}: it becomes
                                        the guideline in force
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
                                        :message="discard.errors.lock_version"
                                    />
                                </form>
                            </div>
                        </template>
                    </section>
                </template>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="section === 'enter'"
            @update:open="(open) => !open && (section = 'force')"
        >
            <DialogContent
                class="max-h-[92dvh] overflow-y-auto p-5 sm:max-w-[1000px]"
                :show-close-button="false"
                data-testid="guideline-enter-dialog"
            >
                <section aria-labelledby="enter-heading">
                    <div class="flex items-start justify-between gap-2">
                        <DialogTitle
                            id="enter-heading"
                            as="h2"
                            class="text-[19px] font-bold"
                        >
                            {{
                                inForce
                                    ? 'Propose a change'
                                    : 'Enter a new version'
                            }}
                        </DialogTitle>
                        <button
                            type="button"
                            :class="closeClass"
                            aria-label="Close"
                            @click="section = 'force'"
                        >
                            ×
                        </button>
                    </div>
                    <DialogDescription
                        class="mt-0.5 text-[12px] text-muted-foreground"
                    >
                        <template v-if="inForce"
                            >Started from version {{ inForce.versionNumber }}
                            · blue boxes changed from version
                            {{ inForce.versionNumber }} · type it from the
                            doctor's signed paper copy</template
                        ><template v-else
                            >Type it from the doctor's signed paper
                            copy</template
                        >
                    </DialogDescription>
                    <p v-if="draft" class="mt-2 text-sm text-muted-foreground">
                        Version {{ draft.versionNumber }} is waiting for
                        approval. Approve or discard it before entering another.
                    </p>
                    <form
                        v-else
                        class="mt-4 space-y-4"
                        novalidate
                        @submit.prevent="submitEntry"
                    >
                        <div
                            class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_120px]"
                        >
                            <div>
                                <label
                                    for="tg-doctor"
                                    class="block text-[12px] font-semibold"
                                    >Signing doctor</label
                                >
                                <input
                                    id="tg-doctor"
                                    v-model="entry.approving_doctor_name"
                                    :class="fieldBox"
                                />
                                <InputError
                                    :message="
                                        entry.errors.approving_doctor_name
                                    "
                                />
                            </div>
                            <div>
                                <label
                                    for="tg-signed"
                                    class="block text-[12px] font-semibold"
                                    >Signed on</label
                                >
                                <DateField
                                    id="tg-signed"
                                    v-model="entry.doctor_signed_on"
                                    class="mt-1.5"
                                    look="box"
                                    calendar-label="Choose the signature date"
                                />
                                <InputError
                                    :message="entry.errors.doctor_signed_on"
                                />
                            </div>
                            <div>
                                <label
                                    for="tg-child"
                                    class="block text-[12px] font-semibold"
                                    >Child under (years)</label
                                >
                                <input
                                    id="tg-child"
                                    v-model="entry.child_age_limit_years"
                                    inputmode="numeric"
                                    :class="[
                                        fieldBox,
                                        inForce &&
                                        String(inForce.childAgeLimitYears) !==
                                            entry.child_age_limit_years.trim()
                                            ? '!bg-[#e8f0fe] dark:bg-blue-500/15!'
                                            : '',
                                    ]"
                                />
                                <InputError
                                    :message="
                                        entry.errors.child_age_limit_years
                                    "
                                />
                            </div>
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
                                        ><span>{{ c.label }}</span>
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
                            v-show="band.value === 'adult' || showChildren"
                            :key="band.value"
                            class="hidden overflow-x-auto md:block"
                        >
                            <table class="w-full text-[14px]">
                                <caption
                                    v-if="band.value === 'child'"
                                    class="pb-1 text-left text-[12px] font-semibold text-muted-foreground"
                                >
                                    Children under
                                    {{
                                        entry.child_age_limit_years
                                    }}
                                </caption>
                                <thead
                                    class="border-b text-left text-[12px] text-[#6e6e73] dark:text-zinc-400"
                                >
                                    <tr>
                                        <th
                                            scope="col"
                                            class="w-[24%] px-2.5 py-2 font-medium"
                                        >
                                            Reading
                                        </th>
                                        <th
                                            v-for="zone in [
                                                'yellow',
                                                'red',
                                            ] as const"
                                            :key="zone"
                                            scope="col"
                                            class="px-2.5 py-2 font-medium"
                                        >
                                            {{
                                                zone === 'yellow'
                                                    ? 'Yellow'
                                                    : 'Red'
                                            }}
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
                                            class="px-2.5 py-2 text-left font-bold"
                                        >
                                            {{ SHORT_LABELS[r] ?? r }}
                                            <span
                                                class="text-[12px] font-normal text-muted-foreground"
                                                >{{
                                                    READING_LABELS[r]?.match(
                                                        /\(([^)]*)\)/,
                                                    )?.[1]
                                                }}</span
                                            >
                                        </th>
                                        <td
                                            v-for="zone in [
                                                'yellow',
                                                'red',
                                            ] as const"
                                            :key="zone"
                                            class="px-2.5 py-2"
                                        >
                                            <div
                                                class="flex items-center gap-1.5 text-[12px] whitespace-nowrap text-muted-foreground"
                                            >
                                                <template
                                                    v-for="direction in [
                                                        'very_low',
                                                        'very_high',
                                                    ] as const"
                                                    :key="direction"
                                                >
                                                    <span
                                                        v-if="
                                                            direction ===
                                                            'very_low'
                                                        "
                                                        >Under</span
                                                    ><span v-else class="ml-1.5"
                                                        >or</span
                                                    >
                                                    <input
                                                        v-model="
                                                            entry.limits[
                                                                key(
                                                                    band.value,
                                                                    r,
                                                                    direction,
                                                                    zone,
                                                                )
                                                            ]
                                                        "
                                                        inputmode="decimal"
                                                        placeholder="—"
                                                        :aria-label="`${band.label}, ${READING_LABELS[r]}, ${direction === 'very_low' ? 'very low' : 'very high'} · ${zone}`"
                                                        :class="[
                                                            limitBox,
                                                            entryChanged(
                                                                band.value,
                                                                r,
                                                                direction,
                                                                zone,
                                                            )
                                                                ? '!bg-[#e8f0fe] dark:bg-blue-500/15!'
                                                                : '!bg-white dark:!bg-card',
                                                        ]"
                                                    /><span
                                                        v-if="
                                                            direction ===
                                                            'very_high'
                                                        "
                                                        >or more</span
                                                    >
                                                </template>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <button
                            type="button"
                            class="hidden text-[12px] font-semibold text-link md:block"
                            @click="showChildren = !showChildren"
                        >
                            {{
                                showChildren
                                    ? 'Hide children limits'
                                    : '+ Children limits'
                            }}
                        </button>
                        <div class="grid gap-4 md:grid-cols-2">
                            <fieldset
                                v-for="list in [
                                    {
                                        field: 'red_flags',
                                        title: 'Red flags (1 to 12)',
                                        zone: 'red',
                                    },
                                    {
                                        field: 'yellow_signs',
                                        title: 'Yellow signs (up to 12)',
                                        zone: 'yellow',
                                    },
                                ] as const"
                                :key="list.field"
                            >
                                <legend class="text-[12px] font-semibold">
                                    {{ list.title }}
                                </legend>
                                <ul class="mt-1.5 flex flex-wrap gap-1.5">
                                    <template
                                        v-for="(text, i) in entry[list.field]"
                                        :key="`${list.field}-${i}`"
                                    >
                                        <li
                                            v-if="text.trim()"
                                            class="inline-flex items-center gap-1 rounded-full py-0.5 pr-1 pl-2.5 text-[12px] font-semibold"
                                            :class="chipClass(list.zone)"
                                        >
                                            {{ text }}
                                            <button
                                                type="button"
                                                class="grid size-5 place-items-center rounded-full hover:bg-black/10"
                                                :aria-label="`Remove ${text}`"
                                                @click="
                                                    entry[list.field].splice(
                                                        i,
                                                        1,
                                                    )
                                                "
                                            >
                                                ×
                                            </button>
                                        </li>
                                    </template>
                                </ul>
                                <div
                                    v-if="entry[list.field].length < 12"
                                    class="mt-2 flex items-center gap-2"
                                >
                                    <input
                                        v-model="newSign[list.field]"
                                        :aria-label="`New ${list.field === 'red_flags' ? 'red flag' : 'yellow sign'}`"
                                        :placeholder="`Type a ${list.field === 'red_flags' ? 'red flag' : 'yellow sign'}`"
                                        class="!mt-0"
                                        :class="fieldBox"
                                        @keydown.enter.prevent="
                                            addSign(list.field)
                                        "
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        class="h-10 shrink-0"
                                        :disabled="!newSign[list.field].trim()"
                                        @click="addSign(list.field)"
                                        >+ Add</Button
                                    >
                                </div>
                                <InputError :message="firstError(list.field)" />
                            </fieldset>
                        </div>
                        <InputError
                            :message="
                                firstError('thresholds') ||
                                entry.errors.idempotency_key
                            "
                        />
                        <div
                            class="flex flex-wrap items-center justify-end gap-2 border-t pt-4"
                        >
                            <span
                                v-if="inForce"
                                class="mr-auto text-[13px] font-semibold text-link"
                                data-testid="entry-change-count"
                                >{{ entryChangeCount }}
                                {{
                                    entryChangeCount === 1
                                        ? 'change'
                                        : 'changes'
                                }}
                                <button
                                    type="button"
                                    class="ml-2 font-normal text-muted-foreground underline"
                                    @click="startFromInForce"
                                >
                                    Start again from version
                                    {{ inForce.versionNumber }}
                                </button></span
                            >
                            <Button
                                type="button"
                                variant="outline"
                                class="h-11 lg:h-9"
                                @click="section = 'force'"
                                >Cancel</Button
                            >
                            <Button
                                type="submit"
                                class="h-11 lg:h-9"
                                :disabled="entry.processing"
                            >
                                {{
                                    entry.processing
                                        ? 'Saving…'
                                        : 'Send for approval'
                                }}
                            </Button>
                        </div>
                    </form>
                </section>
            </DialogContent>
        </Dialog>
    </PageFrame>
</template>
