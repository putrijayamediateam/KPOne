<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CircleCheckBig, Eye } from '@lucide/vue';
import { computed } from 'vue';
import BackLink from '@/components/BackLink.vue';
import SupervisorCheckNote from '@/components/dispensary/SupervisorCheckNote.vue';
import ReadOnlyBanner from '@/components/ReadOnlyBanner.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { RETURN_CHECK_OUTCOMES } from '@/lib/dispensary-returns';
import type { DispensaryReturnsPanel } from '@/lib/dispensary-returns';
import type { DispensarySupervisorCheck } from '@/types';
import MedicineReturnsSection from './Partials/MedicineReturnsSection.vue';

const props = defineProps<{
    dispensary: {
        status: 'completed';
        patient: { name: string; patientNumber: string };
        visit: { visitNumber: string };
        completedAt: string | null;
        billingUrl?: string;
        labelUrl?: string;
        // DSP-26: the Resident Doctor sees this page view only, with the label preview and a back link.
        viewOnly?: boolean;
        backLink?: { label: string; href: string };
    };
    // DSP-7: a separate prop, so the completed-case payload keeps its keys.
    returns?: DispensaryReturnsPanel;
    // DSP-23: set when a CA Supervisor checked the case instead of the doctor.
    supervisorCheck?: DispensarySupervisorCheck | null;
    // CL3: the queue number and how the visit paid, for the header line.
    facts?: { queueNumber: string | null; coverage: string };
}>();

// Page review 29 (owner, 8 Dec 2026, C): three counts in the top card, read from the returns panel the page already gets.
const tiles = computed(() => {
    const lines = props.returns?.lines ?? [];
    const waiting = lines
        .flatMap((line) => line.returns)
        .filter((row) => row.status === 'waiting_check').length;

    return [
        {
            key: 'given',
            value: lines.length,
            label: lines.length === 1 ? 'medicine given' : 'medicines given',
            warn: false,
        },
        {
            key: 'returns',
            value: lines.reduce((sum, line) => sum + line.returnCount, 0),
            label: 'returns recorded',
            warn: false,
        },
        {
            key: 'waiting',
            value: waiting,
            label: 'waiting for a check',
            warn: waiting > 0,
        },
    ];
});
</script>

<template>
    <Head title="Dispensary completed" />
    <main
        class="w-full px-4 py-6 max-lg:[&_[data-slot=button]]:min-h-11 max-lg:[&_[data-slot=select-trigger]]:min-h-11 max-lg:[&_input:not([type=radio]):not([type=checkbox])]:min-h-11 max-lg:[&_select]:min-h-11 max-lg:[&_textarea]:min-h-11"
    >
        <PageHeader title="Dispensary completed">
            <template #back>
                <BackLink
                    v-if="!dispensary.viewOnly"
                    href="/dispensary"
                    label="Dispensary"
                    data-testid="dispensary-back"
                />
                <BackLink
                    v-else-if="dispensary.backLink"
                    :href="dispensary.backLink.href"
                    :label="dispensary.backLink.label"
                    data-testid="dispensary-back"
                />
            </template>
        </PageHeader>
        <!-- DSP-26 (Daniel): one muted view-only line; the back link is the header's outline button. -->
        <ReadOnlyBanner
            v-if="dispensary.viewOnly"
            class="my-4"
            message="View only. You cannot change this case."
        />
        <SupervisorCheckNote
            v-if="supervisorCheck"
            class="mb-4"
            :check="supervisorCheck"
        />
        <!-- Page review 29 (C): the patient, the completed time and the next step in one blue card, with three counts. -->
        <section
            class="mt-4 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))] dark:ring-1 dark:ring-white/5"
            data-testid="dispensary-completed-status"
        >
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
            >
                <div class="flex min-w-0 items-start gap-3">
                    <span
                        class="grid size-10 shrink-0 place-items-center rounded-full bg-success-wash text-success"
                        aria-hidden="true"
                        ><CircleCheckBig class="size-5"
                    /></span>
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold">
                            {{ dispensary.patient.name }}
                        </h2>
                        <!-- CL3: the KP and KPV numbers stay whole when the line wraps. -->
                        <p class="text-sm text-muted-foreground">
                            <span class="whitespace-nowrap">{{
                                dispensary.patient.patientNumber
                            }}</span>
                            ·
                            <span class="whitespace-nowrap">{{
                                dispensary.visit.visitNumber
                            }}</span
                            ><template v-if="facts?.queueNumber">
                                ·
                                <span class="whitespace-nowrap"
                                    >Queue {{ facts.queueNumber }}</span
                                ></template
                            ><template v-if="facts?.coverage">
                                · {{ facts.coverage }}</template
                            >
                        </p>
                    </div>
                </div>
                <div class="flex flex-col gap-2 sm:items-end">
                    <p
                        v-if="dispensary.completedAt"
                        class="inline-flex items-center gap-1.5 self-start rounded-full bg-success-wash px-2.5 py-0.5 text-xs font-semibold text-success sm:self-end"
                    >
                        <span
                            class="size-1.5 rounded-full bg-current"
                            aria-hidden="true"
                        ></span
                        >Completed {{ dispensary.completedAt }}
                    </p>
                    <Button v-if="dispensary.billingUrl" as-child
                        ><Link :href="dispensary.billingUrl"
                            >Continue to Billing</Link
                        ></Button
                    >
                </div>
            </div>
            <dl
                v-if="returns"
                class="mt-4 grid grid-cols-3 gap-2 sm:gap-3"
                data-testid="completed-counts"
            >
                <div
                    v-for="tile in tiles"
                    :key="tile.key"
                    class="flex flex-col-reverse rounded-xl px-3 py-2.5"
                    :class="
                        tile.warn
                            ? 'bg-warning-wash text-warning-strong'
                            : 'bg-card/80 dark:bg-white/5'
                    "
                >
                    <dt
                        class="text-xs"
                        :class="!tile.warn && 'text-muted-foreground'"
                    >
                        {{ tile.label }}
                    </dt>
                    <dd class="text-2xl font-semibold tabular-nums">
                        {{ tile.value }}
                    </dd>
                </div>
            </dl>
        </section>
        <!-- CL3 (demo PharmacyCompleted): the returns on the left; labels, the check help and Registration on the right. -->
        <div
            class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px] lg:items-start"
        >
            <div class="min-w-0">
                <MedicineReturnsSection
                    v-if="returns && returns.lines.length"
                    class="mt-0! rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                    :returns="returns"
                    :view-only="dispensary.viewOnly"
                />
                <p
                    v-else
                    class="rounded-2xl bg-card p-4 text-sm text-muted-foreground shadow-card dark:ring-1 dark:ring-white/5"
                >
                    No medicine lines to return on this case.
                </p>
            </div>
            <aside
                class="flex flex-col gap-4"
                data-testid="dispensary-completed-side"
            >
                <section
                    v-if="dispensary.labelUrl"
                    class="flex flex-col gap-2 rounded-2xl bg-card p-4 text-sm shadow-card dark:ring-1 dark:ring-white/5"
                    data-testid="completed-labels-card"
                >
                    <h2 class="text-[15px] font-semibold">Labels</h2>
                    <Button as-child variant="outline" class="w-full"
                        ><a
                            :href="dispensary.labelUrl"
                            target="_blank"
                            rel="noopener"
                            :data-testid="
                                dispensary.viewOnly ? 'view-labels' : undefined
                            "
                            ><template v-if="dispensary.viewOnly"
                                ><Eye class="size-4" />View labels</template
                            ><template v-else>Print current labels</template
                            ><span class="sr-only">
                                (opens in a new tab)</span
                            ></a
                        ></Button
                    >
                    <p
                        v-if="!dispensary.viewOnly"
                        class="text-xs text-muted-foreground"
                    >
                        Reprints are marked REPRINT and logged.
                    </p>
                </section>
                <details
                    v-if="
                        !dispensary.viewOnly && returns && returns.lines.length
                    "
                    class="group rounded-2xl bg-card text-sm shadow-card dark:ring-1 dark:ring-white/5"
                    data-testid="return-check-explainer"
                >
                    <summary
                        class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-2xl px-4 py-3 text-[15px] font-semibold outline-none focus-visible:ring-3 focus-visible:ring-ring/40 lg:min-h-10 [&::-webkit-details-marker]:hidden"
                    >
                        What the check does
                        <span
                            class="text-muted-foreground transition-transform group-open:rotate-90"
                            aria-hidden="true"
                            >›</span
                        >
                    </summary>
                    <div class="flex flex-col gap-2 px-4 pb-4">
                        <!-- Daniel: the same words as the check panel's outcomes (one source). -->
                        <dl class="grid gap-1.5 text-[13px]">
                            <div
                                v-for="(o, key) in RETURN_CHECK_OUTCOMES"
                                :key="key"
                            >
                                <dt class="font-semibold">{{ o.label }}</dt>
                                <dd class="text-muted-foreground">
                                    {{ o.help }}
                                </dd>
                            </div>
                        </dl>
                        <p class="text-xs text-muted-foreground">
                            Controlled medicines are never quarantined. No
                            refund in KPJaya.
                        </p>
                    </div>
                </details>
                <!-- DSP-26: for the doctor the way back is the header's back link instead. -->
                <Button
                    v-if="!dispensary.backLink"
                    as-child
                    variant="outline"
                    class="w-full"
                >
                    <Link href="/registration">Return to Registration</Link>
                </Button>
            </aside>
        </div>
    </main>
</template>
