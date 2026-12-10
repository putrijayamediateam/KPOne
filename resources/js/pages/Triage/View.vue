<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
import type { TriageZone } from '@/lib/triage-zone';

// TRI-1e (owner, 24 Nov 2026, "ya semua"): the patient's own doctor reads the visit's triage record. View only: no form,
// no lock version or idempotency key, nothing to post. The server recorded this open before it sent the page.
// Page review 16 (owner, 7 Dec 2026): layout C, the chosen triage as reading tiles with the change since the triage
// before it, and a timeline of every triage beside the zone; no outlined boxes.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'My queue', href: '/queue' },
            { title: 'Triage', href: '/queue' },
        ],
    },
});

type Save = {
    sequence: number;
    recordedAt: string;
    recordedBy: string | null;
    readings: Record<string, string | null>;
    guidelineVersion: number | null;
    redFlags: string[];
    yellowSigns: string[];
    suggestedZone: TriageZone | null;
    chosenZone: TriageZone | null;
    reason: string | null;
};
const props = defineProps<{
    visit: {
        visitNumber: string;
        patientName: string;
        patientNumber: string;
        queueNumber: string | null;
        priority: string;
    };
    currentZone: TriageZone | null;
    saves: Save[];
}>();

const fields = [
    { key: 'systolic_bp', label: 'Systolic BP', unit: 'mmHg' },
    { key: 'diastolic_bp', label: 'Diastolic BP', unit: 'mmHg' },
    { key: 'pulse_bpm', label: 'Pulse', unit: 'bpm' },
    { key: 'temperature_celsius', label: 'Temperature', unit: '°C' },
    { key: 'spo2_percent', label: 'SpO2', unit: '%' },
    { key: 'weight_kg', label: 'Weight', unit: 'kg' },
    { key: 'height_cm', label: 'Height', unit: 'cm' },
];
// Blood pressure reads as one tile of two, as on the CA's triage form.
const tiles = [
    {
        label: 'Blood pressure',
        unit: 'mmHg',
        keys: ['systolic_bp', 'diastolic_bp'],
    },
    ...fields
        .slice(2)
        .map((f) => ({ label: f.label, unit: f.unit, keys: [f.key] })),
];
// Daniel (TRI-1e review): show what was measured, not padded decimals ("96.00" reads "96", "37.20" reads "37.2").
// No shared vitals formatter exists yet (design debt DD-117, Queue & TV); this page keeps its own until it does.
const trimReading = (value: string) =>
    value.includes('.') ? value.replace(/\.?0+$/, '') : value;
const unitAfter = (unit: string) => (unit === '%' ? unit : ` ${unit}`);
const zoneLabel = (zone: TriageZone) =>
    ({ red: 'Red zone', yellow: 'Yellow zone', green: 'Green zone' })[zone];
const zoneTone = (zone: TriageZone) =>
    ({ green: 'success', yellow: 'warning', red: 'danger' })[zone] as
        'success' | 'warning' | 'danger';
const zoneWash = (zone: TriageZone) =>
    ({
        green: 'bg-success-wash text-success',
        yellow: 'bg-warning-wash text-warning-strong',
        red: 'bg-destructive/10 text-destructive dark:bg-destructive/20',
    })[zone];
const zoneDot = (zone: TriageZone | null) =>
    zone
        ? { green: 'bg-success', yellow: 'bg-warning', red: 'bg-destructive' }[
              zone
          ]
        : 'bg-muted-foreground/40';

// The timeline picks which triage the tiles show; the newest first.
const selected = ref(0);
const save = computed<Save | null>(() => props.saves[selected.value] ?? null);
const before = computed<Save | null>(
    () => props.saves[selected.value + 1] ?? null,
);
const shown = (s: Save | null, keys: string[]) =>
    keys.every((key) => s?.readings[key])
        ? keys.map((key) => trimReading(s!.readings[key] as string)).join('/')
        : null;
// The change since the triage before this one, worked out on the page from the saves the server already sends.
const change = (keys: string[]) => {
    const now = shown(save.value, keys);
    const earlier = shown(before.value, keys);

    if (!now || !earlier) {
        return null;
    }

    if (now === earlier) {
        return 'Same as before';
    }

    const up =
        Number(save.value!.readings[keys[0]]) >
        Number(before.value!.readings[keys[0]]);

    return `${up ? '↑' : '↓'} from ${earlier}`;
};
const latest = computed(() => props.saves[0] ?? null);
// Page review 20 (owner, 8 Dec 2026): opened from the consultation, Back returns there even after a reload or a new
// app version (both empty the in-memory back trail); opened from a queue board it falls back to My queue as before.
const fromConsultation =
    new URLSearchParams(usePage().url.split('?')[1] ?? '').get('from') ===
    'consultation';
</script>

<template>
    <Head title="Triage" />
    <div class="w-full px-4 py-5 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader
            :title="visit.patientName"
            :description="`Triage${visit.queueNumber ? ` · ${visit.queueNumber}` : ''} · ${visit.patientNumber}`"
        >
            <template #back>
                <BackLink
                    :href="
                        fromConsultation
                            ? `/visits/${encodeURIComponent(visit.visitNumber)}/encounter`
                            : '/queue'
                    "
                    :label="fromConsultation ? 'Consultation' : 'My queue'"
                />
            </template>
        </PageHeader>

        <div
            class="mt-4 grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_340px]"
        >
            <div class="flex min-w-0 flex-col gap-4">
                <section
                    v-if="!save"
                    class="rounded-2xl bg-card p-6 text-sm text-muted-foreground shadow-card dark:ring-1 dark:ring-white/5"
                >
                    No triage yet. The CA records triage before the
                    consultation.
                </section>
                <template v-else>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                        <h2 class="text-[17px] font-semibold">
                            Triage {{ save.sequence }}
                        </h2>
                        <span
                            v-if="selected === 0"
                            class="rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary"
                            >Latest</span
                        >
                        <StatusBadge
                            v-if="save.chosenZone"
                            status="zone"
                            :tone="zoneTone(save.chosenZone)"
                            :label="zoneLabel(save.chosenZone)"
                        />
                        <span v-else class="text-sm text-muted-foreground"
                            >Readings only</span
                        >
                        <p class="w-full text-[12.5px] text-muted-foreground">
                            {{ save.recordedAt
                            }}<span v-if="save.recordedBy">
                                · {{ save.recordedBy }}</span
                            >
                        </p>
                    </div>

                    <dl
                        class="grid grid-cols-2 gap-3 sm:grid-cols-3"
                        data-testid="triage-view-tiles"
                    >
                        <div
                            v-for="tile in tiles"
                            :key="tile.label"
                            class="flex min-w-0 flex-col gap-1 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                            :class="
                                tile.keys.length > 1
                                    ? 'col-span-2 sm:col-span-1'
                                    : ''
                            "
                        >
                            <dt
                                class="text-[12.5px] font-medium text-muted-foreground"
                            >
                                {{ tile.label }}
                            </dt>
                            <dd
                                class="text-[30px] leading-none font-semibold tracking-tight tabular-nums"
                            >
                                <template v-if="shown(save, tile.keys)"
                                    >{{ shown(save, tile.keys)
                                    }}<span
                                        class="text-sm font-normal text-muted-foreground"
                                        >{{ unitAfter(tile.unit) }}</span
                                    ></template
                                >
                                <span
                                    v-else
                                    class="font-normal text-muted-foreground/40"
                                    >—</span
                                >
                            </dd>
                            <dd
                                v-if="change(tile.keys)"
                                class="text-xs text-muted-foreground"
                            >
                                {{ change(tile.keys) }}
                            </dd>
                        </div>
                    </dl>

                    <section
                        class="rounded-2xl bg-card p-5 text-sm shadow-card dark:ring-1 dark:ring-white/5"
                        aria-labelledby="triage-view-signs"
                    >
                        <h3
                            id="triage-view-signs"
                            class="text-[15px] font-semibold"
                        >
                            Red flags and yellow signs
                        </h3>
                        <ul
                            v-if="
                                save.redFlags.length || save.yellowSigns.length
                            "
                            class="mt-3 flex flex-wrap gap-2"
                        >
                            <li
                                v-for="flag in save.redFlags"
                                :key="`red-${flag}`"
                                class="rounded-full bg-destructive/10 px-3.5 py-1.5 text-[13px] font-semibold text-destructive dark:bg-destructive/20"
                            >
                                <span class="sr-only">Red flag: </span
                                >{{ flag }}
                            </li>
                            <li
                                v-for="sign in save.yellowSigns"
                                :key="`yellow-${sign}`"
                                class="rounded-full bg-warning-wash px-3.5 py-1.5 text-[13px] font-semibold text-warning-strong"
                            >
                                <span class="sr-only">Yellow sign: </span
                                >{{ sign }}
                            </li>
                        </ul>
                        <p v-else class="mt-1 text-muted-foreground">
                            No red flags or yellow signs
                        </p>
                        <p
                            class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-[12.5px] text-muted-foreground"
                        >
                            <span
                                v-if="
                                    save.suggestedZone &&
                                    save.suggestedZone !== save.chosenZone
                                "
                                >Guideline suggested
                                {{ zoneLabel(save.suggestedZone) }}</span
                            >
                            <span v-if="save.reason"
                                >Reason {{ save.reason }}</span
                            >
                            <span>{{
                                save.guidelineVersion
                                    ? `Triage guideline v${save.guidelineVersion}`
                                    : 'No guideline in force'
                            }}</span>
                        </p>
                    </section>
                </template>
            </div>

            <aside
                aria-label="Zone and triage history"
                class="flex min-w-0 flex-col gap-3 lg:sticky lg:top-4"
            >
                <section
                    class="rounded-2xl p-5 shadow-card dark:ring-1 dark:ring-white/5"
                    :class="currentZone ? zoneWash(currentZone) : 'bg-card'"
                    data-testid="triage-view-current"
                >
                    <h2 class="text-[12.5px] font-medium">Zone now</h2>
                    <p
                        v-if="currentZone"
                        class="mt-0.5 flex items-center gap-2 text-[26px] leading-tight font-semibold"
                    >
                        <span
                            aria-hidden="true"
                            class="size-3.5 shrink-0 rounded-full"
                            :class="zoneDot(currentZone)"
                        />{{ zoneLabel(currentZone) }}
                    </p>
                    <p v-else-if="saves.length" class="mt-1 text-sm">Triaged</p>
                    <p v-else class="mt-1 text-sm text-muted-foreground">
                        No triage yet
                    </p>
                    <p
                        v-if="
                            latest?.suggestedZone &&
                            latest.chosenZone &&
                            latest.suggestedZone !== latest.chosenZone
                        "
                        class="mt-1 text-[12.5px]"
                    >
                        The guideline suggested
                        {{ zoneLabel(latest.suggestedZone) }}; the CA chose
                        {{ zoneLabel(latest.chosenZone)
                        }}<template v-if="latest.reason"
                            >: {{ latest.reason }}</template
                        >.
                    </p>
                </section>

                <section
                    v-if="saves.length"
                    class="rounded-2xl bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5"
                    aria-labelledby="triage-view-timeline"
                >
                    <h2
                        id="triage-view-timeline"
                        class="text-[15px] font-semibold"
                    >
                        Triage history
                    </h2>
                    <ol class="mt-3 flex flex-col">
                        <li
                            v-for="(item, index) in saves"
                            :key="item.sequence"
                            class="relative pl-6"
                            data-testid="triage-view-save"
                        >
                            <span
                                v-if="index < saves.length - 1"
                                aria-hidden="true"
                                class="absolute top-5 bottom-0 left-[5px] w-0.5 bg-muted-foreground/25"
                            />
                            <span
                                aria-hidden="true"
                                class="absolute top-3.5 left-0 size-3 rounded-full ring-4 ring-card"
                                :class="zoneDot(item.chosenZone)"
                            />
                            <button
                                type="button"
                                class="-mx-2 mb-1 flex min-h-11 w-[calc(100%+1rem)] flex-col rounded-xl px-3 py-2 text-left text-sm transition-colors focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                                :class="
                                    selected === index
                                        ? 'row-chosen'
                                        : 'hover:bg-muted/50'
                                "
                                :aria-current="
                                    selected === index ? 'true' : undefined
                                "
                                @click="selected = index"
                            >
                                <span
                                    :class="
                                        selected === index
                                            ? 'font-semibold'
                                            : 'font-medium'
                                    "
                                    >Triage {{ item.sequence
                                    }}<template v-if="item.chosenZone">
                                        ·
                                        {{
                                            zoneLabel(item.chosenZone)
                                        }}</template
                                    ></span
                                >
                                <span
                                    class="text-[12.5px] text-muted-foreground"
                                    >{{ item.recordedAt
                                    }}<template v-if="item.recordedBy">
                                        · {{ item.recordedBy }}</template
                                    ></span
                                >
                            </button>
                        </li>
                    </ol>
                </section>

                <p
                    class="text-sm text-muted-foreground"
                    data-testid="triage-view-note"
                >
                    View only. The CA records triage; you cannot change it here.
                </p>
            </aside>
        </div>
    </div>
</template>
