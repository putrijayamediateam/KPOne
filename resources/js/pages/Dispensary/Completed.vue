<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Eye } from '@lucide/vue';
import SupervisorCheckNote from '@/components/dispensary/SupervisorCheckNote.vue';
import ReadOnlyBanner from '@/components/ReadOnlyBanner.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import type { DispensaryReturnsPanel } from '@/lib/dispensary-returns';
import type { DispensarySupervisorCheck } from '@/types';
import MedicineReturnsSection from './Partials/MedicineReturnsSection.vue';

defineProps<{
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
</script>

<template>
    <Head title="Dispensary completed" />
    <main
        class="mx-auto w-full max-w-5xl px-4 py-6 max-lg:[&_[data-slot=button]]:min-h-11 max-lg:[&_[data-slot=select-trigger]]:min-h-11 max-lg:[&_input:not([type=radio]):not([type=checkbox])]:min-h-11 max-lg:[&_select]:min-h-11 max-lg:[&_textarea]:min-h-11"
    >
        <Link
            v-if="!dispensary.viewOnly"
            href="/dispensary"
            class="mb-1 inline-flex min-h-7 items-center gap-1 text-[13px] font-medium text-primary hover:underline max-lg:min-h-11"
            data-testid="dispensary-back"
            ><ArrowLeft class="size-3.5" aria-hidden="true" />Dispensary</Link
        >
        <PageHeader
            title="Dispensary completed"
            :description="`${dispensary.patient.name} · ${dispensary.patient.patientNumber} · ${dispensary.visit.visitNumber}`"
        >
            <!-- CL3: the same line, with the KP and KPV numbers kept whole when it wraps. -->
            <template #description
                >{{ dispensary.patient.name }} ·
                <span class="whitespace-nowrap">{{
                    dispensary.patient.patientNumber
                }}</span>
                ·
                <span class="whitespace-nowrap">{{
                    dispensary.visit.visitNumber
                }}</span
                ><template v-if="facts?.queueNumber">
                    ·
                    <span class="whitespace-nowrap">{{
                        facts.queueNumber
                    }}</span></template
                ><template v-if="facts?.coverage">
                    · {{ facts.coverage }}</template
                ></template
            >
            <template #actions>
                <Button
                    v-if="dispensary.labelUrl"
                    as-child
                    variant="outline"
                    size="sm"
                    ><a
                        :href="dispensary.labelUrl"
                        target="_blank"
                        rel="noopener"
                        :data-testid="
                            dispensary.viewOnly ? 'view-labels' : undefined
                        "
                        ><template v-if="dispensary.viewOnly"
                            ><Eye class="size-4" />View labels</template
                        ><template v-else>Print current labels</template></a
                    ></Button
                >
                <!-- DSP-26: for the doctor this is the back link (to the consultation or Registration). -->
                <Button as-child variant="outline" size="sm">
                    <Link
                        v-if="dispensary.backLink"
                        :href="dispensary.backLink.href"
                        ><ArrowLeft class="size-4" />{{
                            dispensary.backLink.label
                        }}</Link
                    >
                    <Link v-else href="/registration"
                        >Return to Registration</Link
                    >
                </Button>
                <!-- CL3: on a phone the next step, Billing, comes first. -->
                <Button
                    v-if="dispensary.billingUrl"
                    as-child
                    size="sm"
                    class="max-sm:order-first"
                    ><Link :href="dispensary.billingUrl"
                        >Continue to Billing</Link
                    ></Button
                >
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
        <!-- CL3 (demo PharmacyCompleted): the case on the left; what the return check does and the labels on the right. -->
        <div
            class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px] lg:items-start"
        >
            <div class="min-w-0">
                <!-- CL3: the completed time and the read-only note in one status card, as in the demo. -->
                <section
                    v-if="dispensary.completedAt || !dispensary.viewOnly"
                    class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border bg-card px-4 py-3 shadow-card"
                    data-testid="dispensary-completed-status"
                >
                    <p
                        v-if="dispensary.completedAt"
                        class="inline-flex items-center gap-1.5 rounded-full bg-success-wash px-2.5 py-0.5 text-xs font-semibold text-success"
                    >
                        <span
                            class="size-1.5 rounded-full bg-current"
                            aria-hidden="true"
                        ></span
                        >Completed {{ dispensary.completedAt }}
                    </p>
                    <p
                        v-if="!dispensary.viewOnly"
                        class="min-w-60 flex-1 text-sm text-muted-foreground"
                    >
                        This case is read-only. Fulfilment has finished and it
                        cannot be returned to the doctor.
                        <template v-if="returns?.lines.length"
                            >If the patient brings medicine back, record it
                            under Medicine returns.</template
                        >
                    </p>
                </section>
                <MedicineReturnsSection
                    v-if="returns && returns.lines.length"
                    class="mt-4! rounded-xl border bg-card p-4 shadow-card sm:p-5"
                    :returns="returns"
                    :view-only="dispensary.viewOnly"
                />
            </div>
            <aside
                v-if="!dispensary.viewOnly"
                class="flex flex-col gap-4 lg:mt-4"
                data-testid="dispensary-completed-side"
            >
                <section
                    v-if="returns && returns.lines.length"
                    class="flex flex-col gap-2 rounded-xl border bg-card p-4 text-sm shadow-card"
                    data-testid="return-check-explainer"
                >
                    <h2 class="text-[15px] font-semibold">
                        What the check does
                    </h2>
                    <dl class="grid gap-1.5 text-[13px]">
                        <div>
                            <dt class="font-semibold">Dispose</dt>
                            <dd class="text-muted-foreground">
                                No stock change
                            </dd>
                        </div>
                        <div>
                            <dt class="font-semibold">Quarantine</dt>
                            <dd class="text-muted-foreground">
                                Goes to Patient Returns, never dispensed again
                            </dd>
                        </div>
                        <div>
                            <dt class="font-semibold">Refuse</dt>
                            <dd class="text-muted-foreground">
                                Recorded by mistake; frees the quantity
                            </dd>
                        </div>
                    </dl>
                    <p class="text-xs text-muted-foreground">
                        Controlled medicines are never quarantined. No refund in
                        KPOne.
                    </p>
                    <Link
                        v-if="returns.canCheck"
                        href="/dispensary/returns-to-check"
                        class="inline-flex min-h-8 items-center self-start text-[13px] font-medium text-primary hover:underline max-lg:min-h-11"
                        >All returns to check ›</Link
                    >
                </section>
                <section
                    v-if="dispensary.labelUrl"
                    class="flex flex-col gap-2 rounded-xl border bg-card p-4 text-sm shadow-card"
                    data-testid="completed-labels-card"
                >
                    <h2 class="text-[15px] font-semibold">Labels</h2>
                    <p class="text-xs text-muted-foreground">
                        A reprint shows REPRINT and is logged. It prints the
                        saved lines as they are now.
                    </p>
                    <a
                        :href="dispensary.labelUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex min-h-8 items-center self-start text-[13px] font-medium text-primary hover:underline max-lg:min-h-11"
                        >Open label preview ›<span class="sr-only">
                            (opens in a new tab)</span
                        ></a
                    >
                </section>
            </aside>
        </div>
    </main>
</template>
