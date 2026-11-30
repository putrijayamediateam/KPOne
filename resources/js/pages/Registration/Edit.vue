<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { OperationalSelect } from '@/components/ui/select';
import VisitReasonPicker from '@/components/visit/VisitReasonPicker.vue';
import type { VisitReasonOption } from '@/components/visit/VisitReasonPicker.vue';
import type { BranchContext, VisitDetail, VisitOptions } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Patient Registration', href: '/registration' }],
    },
});
const props = defineProps<{ visit: VisitDetail; options: VisitOptions }>();
const showInfo = ref(true);
const visitUrl = `/visits/${props.visit.visitNumber}`;
// Dialog behaviour: Escape closes back to the visit.
const closeOnEscape = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && !event.defaultPrevented) {
        router.visit(visitUrl);
    }
};
onMounted(() => window.addEventListener('keydown', closeOnEscape));
onBeforeUnmount(() => window.removeEventListener('keydown', closeOnEscape));
const visitTypeOptions = [
    { value: 'consultation', label: 'Consultation' },
    { value: 'otc', label: 'OTC' },
];
const coverageOptions = [
    { value: 'self_pay', label: 'Self-pay' },
    { value: 'panel', label: 'Panel' },
];
const priorityOptions = [
    { value: 'normal', label: 'Normal' },
    { value: 'urgent', label: 'Urgent' },
];
const doctorOptions = [
    { value: '', label: 'No doctor' },
    ...props.options.doctors.map((doctor) => ({
        value: doctor.id,
        label: doctor.name,
    })),
];
const panelOptions = [
    { value: '', label: 'Select Panel' },
    ...props.options.panels.map((panel) => ({
        value: panel.id,
        label: panel.name,
    })),
];
const page = usePage<{ branchContext: BranchContext }>();
const selectedVisitReasons = ref<VisitReasonOption[]>(
    props.visit.visitReasons.structured.map((reason) => ({
        publicId: reason.publicId,
        name: reason.label,
    })),
);
const form = useForm({
    expected_branch_id: page.props.branchContext?.active?.id ?? 0,
    lock_version: props.visit.lockVersion,
    queue_lock_version: props.visit.queue?.lockVersion ?? null,
    visit_type: props.visit.visitType,
    assigned_doctor_user_id: props.visit.doctor?.id ?? '',
    visit_reason_public_ids: props.visit.visitReasons.structured.map(
        (reason) => reason.publicId,
    ),
    coverage_type: props.visit.coverage.type,
    panel_id: props.visit.coverage.panelId ?? '',
    coverage_member_reference: props.visit.coverage.memberReference ?? '',
    coverage_panel_note: props.visit.coverage.panelNote ?? '',
    panel_note_panel_id: props.visit.coverage.panelId ?? '',
    panel_note_idempotency_key: crypto.randomUUID(),
    priority: props.visit.priority,
});
watch(
    () => form.panel_id,
    (panelId) => {
        form.coverage_panel_note = '';
        form.panel_note_panel_id = panelId;
    },
);
watch(
    () => form.coverage_type,
    (coverage) => {
        if (coverage === 'self_pay') {
            form.coverage_panel_note = '';
            form.panel_note_panel_id = '';
        } else {
            form.panel_note_panel_id = form.panel_id;
        }
    },
);
const submit = () => {
    form.transform((data) => {
        if (props.visit.visitReasons.structured.length) {
            return data;
        }

        const legacy = { ...data };
        Reflect.deleteProperty(legacy, 'visit_reason_public_ids');

        return legacy;
    }).patch(`/visits/${props.visit.visitNumber}`);
};
const errorFor = (key: string) => (form.errors as Record<string, string>)[key];
</script>

<template>
    <Head :title="`Edit ${visit.visitNumber}`" />
    <!-- Clean Look port (demo VisitEdit): a dialog-style card, the form on the left, what changes and the rules beside it. -->
    <div aria-hidden="true" class="fixed inset-0 z-20 bg-black/30"></div>
    <main
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-visit-title"
        class="relative z-30 mx-auto my-10 flex max-h-[calc(100vh-72px)] w-[min(920px,calc(100%-32px))] flex-col gap-4 overflow-y-auto rounded-[20px] border border-white/65 bg-card/95 px-6 pt-[22px] pb-6 shadow-[0_24px_64px_rgba(0,0,0,0.18),0_2px_8px_rgba(0,0,0,0.06)] backdrop-blur-xl max-sm:rounded-b-none max-sm:px-4"
    >
        <header class="flex items-start gap-3">
            <div class="flex min-w-0 flex-col gap-1">
                <h1
                    id="edit-visit-title"
                    class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                >
                    Edit visit
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    Front desk · {{ visit.visitNumber }}
                </p>
            </div>
            <div class="ml-auto flex items-center gap-2">
                <Button
                    type="button"
                    variant="ghost"
                    class="rounded-full bg-muted hover:bg-muted/70"
                    :aria-expanded="showInfo ? 'true' : 'false'"
                    @click="showInfo = !showInfo"
                    >{{
                        showInfo ? 'Hide helpful info' : 'Show helpful info'
                    }}</Button
                >
                <Link
                    :href="visitUrl"
                    aria-label="Close"
                    class="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:size-11"
                    ><X class="size-4"
                /></Link>
            </div>
        </header>
        <div class="flex flex-wrap items-start gap-4">
            <div class="min-w-0 flex-[999_1_480px]">
                <h2 class="text-[17px] font-semibold">Edit registered Visit</h2>
                <p class="mb-3 font-mono text-[13px] text-muted-foreground">
                    {{ visit.visitNumber }} · {{ visit.patient.fullName }}
                </p>
                <form class="space-y-4" @submit.prevent="submit">
                    <section class="rounded-lg border bg-card p-4 shadow-card">
                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="grid gap-1" for="visit-type"
                                ><span class="text-sm font-medium"
                                    >Visit type</span
                                ><OperationalSelect
                                    trigger-class="max-lg:min-h-11"
                                    id="visit-type"
                                    v-model="form.visit_type"
                                    label="Visit type"
                                    :options="visitTypeOptions"
                            /></label>
                            <label class="grid gap-1" for="assigned-doctor"
                                ><span class="text-sm font-medium">Doctor</span
                                ><OperationalSelect
                                    trigger-class="max-lg:min-h-11"
                                    id="assigned-doctor"
                                    v-model="form.assigned_doctor_user_id"
                                    label="Doctor"
                                    :options="doctorOptions" /><InputError
                                    :message="
                                        errorFor('assigned_doctor_user_id')
                                    "
                            /></label>
                            <div class="grid gap-1 md:col-span-2">
                                <span class="text-sm font-medium"
                                    >Visit Reason</span
                                >
                                <VisitReasonPicker
                                    v-if="visit.visitReasons.structured.length"
                                    v-model="form.visit_reason_public_ids"
                                    v-model:selected="selectedVisitReasons"
                                    :error="errorFor('visit_reason_public_ids')"
                                />
                                <div
                                    v-else
                                    class="rounded-md border bg-muted/30 px-3 py-2 text-sm"
                                >
                                    <p class="whitespace-pre-wrap">
                                        {{
                                            visit.visitReasons.legacy ??
                                            'Not recorded.'
                                        }}
                                    </p>
                                    <p
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        Historical free-text Visit Reason is
                                        preserved unchanged.
                                    </p>
                                </div>
                            </div>
                            <label class="grid gap-1" for="coverage-type"
                                ><span class="text-sm font-medium"
                                    >Coverage</span
                                ><OperationalSelect
                                    trigger-class="max-lg:min-h-11"
                                    id="coverage-type"
                                    v-model="form.coverage_type"
                                    label="Coverage"
                                    :options="coverageOptions"
                            /></label>
                            <label class="grid gap-1" for="visit-priority"
                                ><span class="text-sm font-medium"
                                    >Priority</span
                                ><OperationalSelect
                                    trigger-class="max-lg:min-h-11"
                                    id="visit-priority"
                                    v-model="form.priority"
                                    label="Priority"
                                    :options="priorityOptions"
                            /></label>
                            <div
                                v-if="form.coverage_type === 'panel'"
                                class="grid gap-4 md:col-span-2 md:grid-cols-2 md:items-start"
                            >
                                <label
                                    class="grid min-w-0 content-start gap-1"
                                    for="panel-id"
                                    ><span class="text-sm font-medium"
                                        >Panel</span
                                    ><OperationalSelect
                                        id="panel-id"
                                        v-model="form.panel_id"
                                        label="Panel"
                                        :options="panelOptions"
                                        trigger-class="h-10 max-lg:min-h-11" /><InputError
                                        :message="errorFor('panel_id')"
                                /></label>
                                <label
                                    class="grid min-w-0 content-start gap-1"
                                    for="coverage-member-reference"
                                    ><span class="text-sm font-medium"
                                        >Member/staff reference</span
                                    ><input
                                        id="coverage-member-reference"
                                        v-model="form.coverage_member_reference"
                                        autocomplete="off"
                                        class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:h-11" /><InputError
                                        :message="
                                            errorFor(
                                                'coverage_member_reference',
                                            )
                                        "
                                /></label>
                                <label
                                    class="grid gap-1 md:col-span-2"
                                    for="coverage-panel-note"
                                >
                                    <span class="text-sm font-medium"
                                        >Panel note (optional)</span
                                    >
                                    <textarea
                                        id="coverage-panel-note"
                                        aria-label="Panel note (optional)"
                                        aria-describedby="coverage-panel-note-count"
                                        v-model="form.coverage_panel_note"
                                        rows="2"
                                        maxlength="500"
                                        class="w-full resize-y rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        data-testid="registration-panel-note"
                                    />
                                    <span
                                        id="coverage-panel-note-count"
                                        class="text-xs text-muted-foreground"
                                        >{{ form.coverage_panel_note.length }} /
                                        500</span
                                    >
                                    <InputError
                                        :message="
                                            errorFor('coverage_panel_note') ||
                                            errorFor(
                                                'panel_note_idempotency_key',
                                            )
                                        "
                                    />
                                </label>
                            </div>
                        </div>
                    </section>
                    <InputError
                        :message="
                            errorFor('expected_branch_id') ||
                            errorFor('lock_version') ||
                            errorFor('queue_lock_version') ||
                            errorFor('queue')
                        "
                    />
                    <div
                        class="sticky bottom-0 z-10 flex justify-end gap-3 bg-card/95 py-2"
                    >
                        <Button
                            variant="ghost"
                            size="lg"
                            as-child
                            class="rounded-full bg-muted hover:bg-muted/70"
                            ><Link :href="visitUrl">Back</Link></Button
                        >
                        <Button
                            type="submit"
                            size="lg"
                            class="rounded-full"
                            :disabled="form.processing"
                            >Save Visit</Button
                        >
                    </div>
                </form>
            </div>
            <aside
                v-if="showInfo"
                aria-label="Helpful information"
                class="flex w-full min-w-0 flex-[1_1_260px] flex-col gap-3 lg:max-w-[300px]"
            >
                <section
                    class="rounded-[14px] border bg-card px-5 py-4 shadow-card"
                    aria-live="polite"
                >
                    <h2 class="text-[15px] font-semibold">What changes</h2>
                    <p class="mt-1 text-[13px] text-muted-foreground">
                        {{
                            form.isDirty
                                ? 'You have unsaved changes.'
                                : 'Nothing changed yet.'
                        }}
                    </p>
                    <Button
                        type="button"
                        variant="ghost"
                        class="mt-3 w-full rounded-full bg-muted hover:bg-muted/70"
                        :disabled="!form.isDirty"
                        @click="form.reset()"
                        >Undo my changes</Button
                    >
                </section>
                <section
                    class="rounded-[14px] border bg-card px-5 py-4 shadow-card"
                >
                    <h2 class="text-[15px] font-semibold">Rules</h2>
                    <p class="mt-1 text-[13px] text-muted-foreground">
                        Only a registered or waiting visit can be edited. The
                        queue number stays the same.
                    </p>
                    <p class="mt-2 text-[13px] text-muted-foreground">
                        If someone else saved this visit after you opened it,
                        KPOne refuses the save and asks you to reload.
                    </p>
                </section>
                <section
                    class="rounded-[14px] border bg-card px-5 py-4 shadow-card"
                >
                    <h2 class="text-[15px] font-semibold">About this page</h2>
                    <p class="mt-1 text-[13px] text-muted-foreground">
                        Changes a registered visit: visit type, doctor, visit
                        reasons and coverage.
                    </p>
                </section>
            </aside>
        </div>
    </main>
</template>
