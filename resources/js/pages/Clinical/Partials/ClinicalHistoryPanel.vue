<script setup lang="ts">
import { ArrowLeft, LoaderCircle } from '@lucide/vue';
import { onBeforeUnmount, ref } from 'vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import { formatDate, formatDateTime } from '@/lib/presentation';
import type {
    ClinicalHistoryDetailPage,
    ClinicalHistorySummary,
} from '@/types';

defineProps<{ history: ClinicalHistorySummary[]; timeZone: string }>();
const selected = ref<ClinicalHistoryDetailPage | null>(null);
const selectedInvoiceUrl = ref<string | null>(null);
const loadingUrl = ref<string | null>(null);
const error = ref('');
let controller: AbortController | null = null;

const display = (value: number | string | null, suffix = '') =>
    value === null ? 'Not recorded' : `${value}${suffix}`;
const load = async (item: ClinicalHistorySummary) => {
    controller?.abort();
    const request = new AbortController();
    controller = request;
    loadingUrl.value = item.viewUrl;
    error.value = '';

    try {
        const response = await fetch(item.viewUrl, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            signal: request.signal,
            headers: { Accept: 'application/json' },
        });

        if (!response.ok) {
            throw new Error('Historical Encounter unavailable.');
        }

        selected.value = (await response.json()) as ClinicalHistoryDetailPage;
        selectedInvoiceUrl.value = item.invoiceUrl ?? null;
    } catch (caught) {
        if (!(caught instanceof DOMException && caught.name === 'AbortError')) {
            selected.value = null;
            selectedInvoiceUrl.value = null;
            error.value = 'This previous consultation is unavailable.';
        }
    } finally {
        if (controller === request) {
            controller = null;
            loadingUrl.value = null;
        }
    }
};
onBeforeUnmount(() => controller?.abort());
</script>

<template>
    <div class="flex min-h-0 flex-col lg:max-h-[calc(100vh-5rem)]">
        <!-- Page review 20 (owner, 8 Dec 2026, tab layout C): soft cards, no rules or outlines; read only. -->
        <div class="flex min-h-9 items-center justify-between gap-2">
            <div>
                <h2 class="sr-only">Patient History</h2>
                <p class="text-[12.5px] text-muted-foreground">
                    Read-only previous consultations. Open any visit for the
                    full note.
                </p>
            </div>
            <Button
                v-if="selected"
                type="button"
                size="sm"
                variant="ghost"
                @click="
                    selected = null;
                    selectedInvoiceUrl = null;
                "
            >
                <ArrowLeft class="size-4" /> Recent visits
            </Button>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto py-3 lg:pr-1">
            <p
                v-if="error"
                role="alert"
                class="mb-3 rounded-2xl bg-warning-wash p-3 text-sm text-warning-strong"
            >
                {{ error }}
            </p>

            <template v-if="!selected">
                <div v-if="history.length" class="grid gap-2">
                    <div
                        v-for="item in history"
                        :key="item.viewUrl"
                        class="flex items-center gap-3 rounded-2xl bg-card-quiet px-4 py-3"
                        data-testid="history-card"
                    >
                        <div class="min-w-0 flex-1">
                            <div
                                class="flex flex-wrap items-baseline justify-between gap-x-3"
                            >
                                <span class="truncate text-sm font-semibold"
                                    >{{ formatDate(item.startedAt, timeZone)
                                    }}<template v-if="item.primaryDiagnosis">
                                        · {{ item.primaryDiagnosis }}</template
                                    ></span
                                >
                                <span
                                    class="truncate text-xs text-muted-foreground"
                                    >{{ item.attendingClinician }}</span
                                >
                            </div>
                            <div class="truncate text-xs text-muted-foreground">
                                {{ item.branch
                                }}<template v-if="item.bloodPressure">
                                    · BP {{ item.bloodPressure.systolic }}/{{
                                        item.bloodPressure.diastolic
                                    }}</template
                                ><template v-if="item.visitReason">
                                    · {{ item.visitReason }}</template
                                >
                            </div>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="rounded-full"
                            :disabled="loadingUrl !== null"
                            @click="load(item)"
                        >
                            <LoaderCircle
                                v-if="loadingUrl === item.viewUrl"
                                class="size-4 animate-spin"
                            />
                            View
                        </Button>
                    </div>
                </div>
                <p
                    v-else
                    class="py-8 text-center text-sm text-muted-foreground"
                >
                    No previous consultations.
                </p>
            </template>

            <article v-else class="space-y-4 text-sm">
                <header class="rounded-2xl bg-card-quiet p-4">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div>
                            <p class="font-semibold">Previous Consultation</p>
                            <p class="text-xs text-muted-foreground">
                                Read only
                            </p>
                        </div>
                        <ActionLink
                            v-if="selectedInvoiceUrl"
                            :href="selectedInvoiceUrl"
                            variant="outline"
                            size="sm"
                            >Open full page</ActionLink
                        >
                    </div>
                    <dl class="mt-3 grid grid-cols-2 gap-2 text-xs">
                        <div>
                            <dt class="text-muted-foreground">Date</dt>
                            <dd>
                                {{
                                    formatDateTime(
                                        selected.encounter.startedAt,
                                        timeZone,
                                    )
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Branch</dt>
                            <dd>{{ selected.branch.name }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Clinician</dt>
                            <dd>{{ selected.encounter.attendingClinician }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Visit</dt>
                            <dd class="font-mono">
                                {{ selected.visit.visitNumber }}
                            </dd>
                        </div>
                    </dl>
                </header>

                <section>
                    <h3 class="mb-2 text-[13px] font-semibold">Vitals</h3>
                    <dl class="grid grid-cols-2 gap-2 text-xs sm:grid-cols-3">
                        <div class="rounded-xl bg-card-quiet px-3 py-2">
                            <dt class="text-muted-foreground">
                                Blood pressure
                            </dt>
                            <dd>
                                {{
                                    selected.vitals.systolicBp !== null &&
                                    selected.vitals.diastolicBp !== null
                                        ? `${selected.vitals.systolicBp} / ${selected.vitals.diastolicBp} mmHg`
                                        : 'Not recorded'
                                }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-card-quiet px-3 py-2">
                            <dt class="text-muted-foreground">Pulse</dt>
                            <dd>
                                {{ display(selected.vitals.pulseBpm, ' bpm') }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-card-quiet px-3 py-2">
                            <dt class="text-muted-foreground">Temperature</dt>
                            <dd>
                                {{
                                    display(
                                        selected.vitals.temperatureCelsius,
                                        ' °C',
                                    )
                                }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-card-quiet px-3 py-2">
                            <dt class="text-muted-foreground">SpO₂</dt>
                            <dd>
                                {{ display(selected.vitals.spo2Percent, '%') }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-card-quiet px-3 py-2">
                            <dt class="text-muted-foreground">Weight</dt>
                            <dd>
                                {{ display(selected.vitals.weightKg, ' kg') }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-card-quiet px-3 py-2">
                            <dt class="text-muted-foreground">Height / BMI</dt>
                            <dd>
                                {{ display(selected.vitals.heightCm, ' cm') }} ·
                                {{ display(selected.vitals.bmi) }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section>
                    <h3 class="mb-2 text-[13px] font-semibold">
                        Clinical Note
                    </h3>
                    <p
                        class="rounded-2xl bg-card-quiet p-4 leading-relaxed whitespace-pre-wrap"
                    >
                        {{
                            selected.encounter.clinicalNote ??
                            'No clinical note recorded.'
                        }}
                    </p>
                </section>

                <section>
                    <h3 class="mb-2 text-[13px] font-semibold">Diagnoses</h3>
                    <ol v-if="selected.diagnoses.length" class="grid gap-2">
                        <li
                            v-for="(diagnosis, index) in selected.diagnoses"
                            :key="`${index}-${diagnosis.diagnosisText}`"
                            class="rounded-xl bg-card-quiet px-3 py-2"
                        >
                            <div class="font-medium">
                                {{ index + 1 }}. {{ diagnosis.diagnosisText }}
                                <span
                                    v-if="diagnosis.isPrimary"
                                    class="text-xs text-success"
                                    >Primary</span
                                >
                            </div>
                            <div
                                v-if="
                                    diagnosis.diagnosisCode &&
                                    diagnosis.codeSystem
                                "
                                class="font-mono text-xs text-muted-foreground"
                            >
                                {{ diagnosis.codeSystem }} ·
                                {{ diagnosis.diagnosisCode }}
                            </div>
                        </li>
                    </ol>
                    <p v-else class="text-muted-foreground">
                        No diagnosis recorded.
                    </p>
                </section>
            </article>
        </div>
    </div>
</template>
