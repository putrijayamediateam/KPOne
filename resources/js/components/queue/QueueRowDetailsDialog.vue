<script setup lang="ts">
import { LoaderCircle } from '@lucide/vue';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { StatusBadge } from '@/components/ui/status';
import { JsonRequestError, requestJson } from '@/lib/json-client';

// Q-16c (owner decisions 25 Nov 2026): the details of one board row, as a right-hand side panel from 1280 px and a full-screen sheet below. Read only. It is offered only where the board already shows
// the viewer the triage zone (CA, CA Supervisor, Medical Assistant and the patient's own doctor), and the server checks that again
// and records each open. Age (never the date of birth), allergies, last BP, last visit, who pays, the reason and the triage readings.
type Details = {
    visitNumber: string;
    ageYears: number | null;
    sex: string;
    allergyStatus: string;
    allergies: string[];
    lastBp: { systolic: number; diastolic: number; on: string } | null;
    lastVisit: { visitNumber: string; on: string | null } | null;
    coverageLabel: string;
    memberReference: string | null;
    reason: string | null;
    triage: {
        zone: string | null;
        recordedAt: string;
        readings: Record<string, string | null>;
    } | null;
};

const props = defineProps<{
    visitNumber: string | null;
    patientLabel?: string;
}>();
const emit = defineEmits<{ close: [] }>();
const details = ref<Details | null>(null);
let lastVisit: string | null = null;
const loading = ref(false);
const error = ref('');
let requestSequence = 0;

watch(
    () => props.visitNumber,
    async (visitNumber) => {
        const sequence = ++requestSequence;
        details.value = null;
        error.value = '';
        loading.value = visitNumber !== null;
        lastVisit = visitNumber ?? lastVisit;

        if (!visitNumber) {
            return;
        }

        try {
            const body = await requestJson<{ details: Details }>(
                `/visits/${encodeURIComponent(visitNumber)}/queue/details`,
            );

            if (sequence === requestSequence) {
                details.value = body.details;
            }
        } catch (e) {
            if (sequence !== requestSequence) {
                return;
            }

            error.value =
                e instanceof JsonRequestError && e.status === 403
                    ? 'You may not open the details of this patient.'
                    : 'The details could not be loaded. Try again.';
        } finally {
            if (sequence === requestSequence) {
                loading.value = false;
            }
        }
    },
    { immediate: true },
);

// Escape or Close returns focus to the row's menu button (the menu item that opened this is already gone).
const restoreFocus = (event: Event) => {
    event.preventDefault();
    document
        .querySelector<HTMLElement>(
            `[data-row-menu="${CSS.escape(lastVisit ?? '')}"]`,
        )
        ?.focus();
};
const allergyText = (d: Details) =>
    d.allergies.length > 0
        ? d.allergies.join(', ')
        : d.allergyStatus === 'no_known_allergies'
          ? 'None known'
          : 'Not yet reviewed';
// Display only: 37.80 shows as 37.8 and 97.00 as 97; the stored reading is unchanged.
const reading = (d: Details, key: string) =>
    d.triage?.readings[key]?.replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '') ??
    '–';
const zoneLabel = (zone: string) =>
    `${zone.charAt(0).toUpperCase()}${zone.slice(1)} zone`;
const vitalTiles = (d: Details) => [
    {
        label: 'BP mmHg',
        value: `${reading(d, 'systolic_bp')}/${reading(d, 'diastolic_bp')}`,
    },
    { label: 'Pulse bpm', value: reading(d, 'pulse_bpm') },
    { label: 'Temp °C', value: reading(d, 'temperature_celsius') },
    { label: 'SpO₂ %', value: reading(d, 'spo2_percent') },
];
</script>

<template>
    <Sheet
        :open="visitNumber !== null"
        @update:open="(v) => !v && emit('close')"
    >
        <SheetContent
            data-testid="queue-row-details"
            side="right"
            @close-auto-focus="restoreFocus"
            class="w-full gap-0 overflow-y-auto sm:max-w-none xl:w-[28rem] xl:max-w-[28rem]"
        >
            <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                <SheetTitle>{{ patientLabel || 'Patient details' }}</SheetTitle>
                <SheetDescription>
                    Read only. Opening this is recorded.
                </SheetDescription>
            </SheetHeader>
            <div class="flex flex-1 flex-col gap-3 px-4 pb-4">
                <div
                    v-if="loading"
                    class="flex items-center gap-2 py-4 text-sm"
                >
                    <LoaderCircle
                        class="size-4 animate-spin"
                        aria-hidden="true"
                    />
                    Loading…
                </div>
                <p
                    v-else-if="error"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ error }}
                </p>
                <template v-else-if="details">
                    <!-- Who this is at a glance; the same fields as the list below, nothing extra. -->
                    <div
                        class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        data-testid="details-summary"
                    >
                        <p class="text-base font-semibold">
                            <span class="sr-only">Age, sex:</span>
                            {{
                                details.ageYears === null
                                    ? 'Age unknown'
                                    : details.ageYears
                            }}
                            · {{ details.sex }}
                        </p>
                        <p class="text-[12.5px] text-white/85">
                            {{ details.coverageLabel }} ·
                            {{ details.reason ?? 'No reason given' }}
                        </p>
                        <p
                            v-if="details.triage"
                            class="mt-1 flex flex-wrap gap-1.5"
                        >
                            <span
                                v-if="details.triage.zone"
                                class="rounded-full bg-white/[0.18] px-2 py-px text-[11.5px]"
                                >{{ zoneLabel(details.triage.zone) }}</span
                            >
                            <span
                                class="rounded-full bg-white/[0.18] px-2 py-px text-[11.5px]"
                                >Triage {{ details.triage.recordedAt }}</span
                            >
                        </p>
                    </div>
                    <section
                        class="rounded-[18px] bg-muted/50 px-4 py-3"
                        aria-labelledby="details-watch"
                    >
                        <h3
                            id="details-watch"
                            class="mb-2 text-sm font-semibold"
                        >
                            Watch for
                        </h3>
                        <dl
                            class="grid grid-cols-[7rem_1fr] gap-x-3 gap-y-1.5 text-sm"
                        >
                            <dt class="text-muted-foreground">Allergies</dt>
                            <dd data-testid="details-allergies">
                                <StatusBadge
                                    v-if="
                                        details.allergies.length === 0 &&
                                        details.allergyStatus !==
                                            'no_known_allergies'
                                    "
                                    status="unknown"
                                    tone="warning"
                                    :label="allergyText(details)"
                                />
                                <template v-else>{{
                                    allergyText(details)
                                }}</template>
                            </dd>
                            <dt class="text-muted-foreground">Last BP</dt>
                            <dd class="tabular-nums">
                                {{
                                    details.lastBp
                                        ? `${details.lastBp.systolic}/${details.lastBp.diastolic} mmHg on ${details.lastBp.on}`
                                        : 'None recorded'
                                }}
                            </dd>
                        </dl>
                    </section>
                    <section
                        class="rounded-[18px] bg-muted/50 px-4 py-3"
                        aria-labelledby="details-vitals"
                    >
                        <h3
                            id="details-vitals"
                            class="mb-2 text-sm font-semibold"
                        >
                            Vitals (triage)
                        </h3>
                        <template v-if="details.triage">
                            <dl
                                class="grid grid-cols-2 gap-2 sm:grid-cols-4"
                                data-testid="details-triage"
                            >
                                <div
                                    v-for="tile in vitalTiles(details)"
                                    :key="tile.label"
                                    class="flex flex-col-reverse rounded-xl bg-card px-3 py-2"
                                >
                                    <dt class="text-xs text-muted-foreground">
                                        {{ tile.label }}
                                    </dt>
                                    <dd
                                        class="text-base font-semibold tabular-nums"
                                    >
                                        {{ tile.value }}
                                    </dd>
                                </div>
                            </dl>
                            <p class="mt-1.5 text-xs text-muted-foreground">
                                Recorded {{ details.triage.recordedAt }}
                            </p>
                        </template>
                        <p v-else class="text-sm">No triage yet</p>
                    </section>
                    <section
                        class="rounded-[18px] bg-muted/50 px-4 py-3"
                        aria-labelledby="details-visit"
                    >
                        <h3
                            id="details-visit"
                            class="mb-2 text-sm font-semibold"
                        >
                            This visit and before
                        </h3>
                        <dl
                            class="grid grid-cols-[7rem_1fr] gap-x-3 gap-y-1.5 text-sm"
                        >
                            <dt class="text-muted-foreground">Coverage</dt>
                            <dd>
                                {{ details.coverageLabel }}
                                <span v-if="details.memberReference">
                                    · {{ details.memberReference }}
                                </span>
                            </dd>
                            <dt class="text-muted-foreground">Reason</dt>
                            <dd>{{ details.reason ?? 'None given' }}</dd>
                            <dt class="text-muted-foreground">Last visit</dt>
                            <dd>
                                {{
                                    details.lastVisit
                                        ? `${details.lastVisit.visitNumber}${details.lastVisit.on ? ` on ${details.lastVisit.on}` : ''}`
                                        : 'No earlier visit'
                                }}
                            </dd>
                        </dl>
                    </section>
                </template>
            </div>
            <div
                class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                data-testid="queue-row-details-foot"
            >
                <Button
                    type="button"
                    variant="secondary"
                    class="min-h-11 flex-1"
                    @click="emit('close')"
                >
                    Close
                </Button>
            </div>
        </SheetContent>
    </Sheet>
</template>
