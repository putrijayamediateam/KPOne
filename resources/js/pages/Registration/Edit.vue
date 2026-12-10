<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import {
    computed,
    defineAsyncComponent,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import VisitReasonPicker from '@/components/visit/VisitReasonPicker.vue';
import type { VisitReasonOption } from '@/components/visit/VisitReasonPicker.vue';
import type { BranchContext, VisitDetail, VisitOptions } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Patient Registration', href: '/registration' }],
    },
});
const props = defineProps<{ visit: VisitDetail; options: VisitOptions }>();
// Page review (owner, 7 Dec 2026, layout B): the visit page drawn blurred and inert behind the dialog, from the same
// visit the page already has; no extra data is sent.
const VisitDetails = defineAsyncComponent(
    () => import('@/pages/Registration/Show.vue'),
);
const visitUrl = `/visits/${props.visit.visitNumber}`;
// Dialog behaviour: Escape closes back to the visit.
const closeOnEscape = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && !event.defaultPrevented) {
        router.visit(visitUrl);
    }
};
onMounted(() => window.addEventListener('keydown', closeOnEscape));
onBeforeUnmount(() => window.removeEventListener('keydown', closeOnEscape));
const visitTypeLabels = { consultation: 'Consultation', otc: 'OTC' } as const;
const coverageLabels = { self_pay: 'Self-pay', panel: 'Panel' } as const;
const priorityLabels = { normal: 'Normal', urgent: 'Urgent' } as const;
const panelOptions = [
    { value: '', label: 'Select Panel' },
    ...props.options.panels.map((panel) => ({
        value: panel.id,
        label: panel.name,
    })),
];
const page = usePage<{ branchContext: BranchContext }>();
const originalReasons: VisitReasonOption[] =
    props.visit.visitReasons.structured.map((reason) => ({
        publicId: reason.publicId,
        name: reason.label,
    }));
const selectedVisitReasons = ref<VisitReasonOption[]>([...originalReasons]);
const form = useForm({
    expected_branch_id: page.props.branchContext?.active?.id ?? 0,
    lock_version: props.visit.lockVersion,
    queue_lock_version: props.visit.queue?.lockVersion ?? null,
    visit_type: props.visit.visitType,
    assigned_doctor_user_id: (props.visit.doctor?.id ?? '') as number | '',
    visit_reason_public_ids: props.visit.visitReasons.structured.map(
        (reason) => reason.publicId,
    ),
    coverage_type: props.visit.coverage.type,
    panel_id: (props.visit.coverage.panelId ?? '') as number | '',
    coverage_member_reference: props.visit.coverage.memberReference ?? '',
    coverage_panel_note: props.visit.coverage.panelNote ?? '',
    panel_note_panel_id: (props.visit.coverage.panelId ?? '') as number | '',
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
// The same doctor cards as Register visit: free, waiting or no room today. A consultation needs a doctor (the server
// refuses one without), so "No doctor" is offered only for OTC; the current doctor stays offered even if not listed.
const doctorCards = computed(() => {
    const doctors = [...props.options.doctors];

    if (
        props.visit.doctor &&
        !doctors.some((doctor) => doctor.id === props.visit.doctor?.id)
    ) {
        doctors.push({
            id: props.visit.doctor.id,
            name: props.visit.doctor.name,
        });
    }

    return [
        ...(form.visit_type === 'otc'
            ? [
                  {
                      value: '' as number | '',
                      name: 'No doctor',
                      note: '',
                      chip: '',
                      tone: 'ok' as const,
                  },
              ]
            : []),
        ...doctors.map((doctor) => ({
            value: doctor.id as number | '',
            name: doctor.name,
            note:
                doctor.free === undefined
                    ? doctor.id === props.visit.doctor?.id
                        ? 'Current doctor'
                        : ''
                    : doctor.room === false
                      ? 'No room today'
                      : doctor.free
                        ? 'Free now'
                        : `${doctor.waiting ?? 0} waiting`,
            chip:
                doctor.free === undefined
                    ? ''
                    : doctor.room === false
                      ? 'No room'
                      : doctor.free
                        ? 'Free'
                        : 'Busy',
            tone: (doctor.room === false
                ? 'mute'
                : doctor.free
                  ? 'ok'
                  : 'warn') as 'ok' | 'warn' | 'mute',
        })),
    ];
});
const chipToneClass = {
    ok: 'bg-success-wash text-success',
    warn: 'bg-warning-wash text-warning-strong',
    mute: 'bg-muted text-muted-foreground',
} as const;
// Owner, 7 Dec 2026: every pill choice slides (SlidingPill); the options carry no fill of their own.
const choiceClass = (on: boolean) =>
    `inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8${on ? ' text-foreground' : ''}`;
const doctorName = (id: number | '') =>
    id === ''
        ? 'No doctor'
        : (doctorCards.value.find((card) => card.value === id)?.name ??
          props.visit.doctor?.name ??
          '—');
const panelName = (id: number | '') =>
    props.options.panels.find((panel) => panel.id === id)?.name ?? 'No Panel';
const reasonNames = (reasons: VisitReasonOption[]) =>
    reasons.map((reason) => reason.name).join(', ') || 'None';
const initial = {
    visit_type: form.visit_type,
    assigned_doctor_user_id: form.assigned_doctor_user_id,
    reasons: reasonNames(originalReasons),
    coverage_type: form.coverage_type,
    panel_id: form.panel_id,
    coverage_member_reference: form.coverage_member_reference,
    coverage_panel_note: form.coverage_panel_note,
    priority: form.priority,
};
// "Your changes": each changed field with what it was, so the CA checks the edit before saving.
const changes = computed(() => {
    const list: { label: string; now: string; was: string }[] = [];
    const add = (label: string, now: string, was: string) => {
        if (now !== was) {
            list.push({ label, now, was });
        }
    };

    add(
        'Visit type',
        visitTypeLabels[form.visit_type],
        visitTypeLabels[initial.visit_type],
    );
    add(
        'Doctor',
        doctorName(form.assigned_doctor_user_id),
        doctorName(initial.assigned_doctor_user_id),
    );
    add(
        'Visit reason',
        reasonNames(selectedVisitReasons.value),
        initial.reasons,
    );
    add(
        'Coverage',
        coverageLabels[form.coverage_type],
        coverageLabels[initial.coverage_type],
    );

    if (form.coverage_type === 'panel') {
        add('Panel', panelName(form.panel_id), panelName(initial.panel_id));
        add(
            'Member reference',
            form.coverage_member_reference || 'empty',
            initial.coverage_member_reference || 'empty',
        );
        add(
            'Panel note',
            form.coverage_panel_note ? 'changed' : 'empty',
            initial.coverage_panel_note ? 'changed' : 'empty',
        );
    }

    add(
        'Priority',
        priorityLabels[form.priority],
        priorityLabels[initial.priority],
    );

    return list;
});
const undoAll = async () => {
    form.reset();
    selectedVisitReasons.value = [...originalReasons];
    // The Panel watchers clear the note when reset puts the Panel back, so restore it after they run.
    await nextTick();
    form.coverage_panel_note = initial.coverage_panel_note;
    form.panel_note_panel_id = initial.panel_id;
};
const initials = computed(() =>
    props.visit.patient.fullName
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase())
        .join(''),
);
const registeredTime = computed(() =>
    new Date(props.visit.registeredAt).toLocaleTimeString('en-GB', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
        timeZone: props.visit.branch.timezone,
    }),
);
const queueLine = computed(() => {
    if (!props.visit.queue) {
        return 'Not in the queue';
    }

    const status = {
        waiting: 'Waiting',
        serving: 'With the doctor',
        removed: 'Left the queue',
    }[props.visit.queue.status];

    return `Queue ${props.visit.queue.queueNumber} · ${status}`;
});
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
    <!-- Clean Look port (demo VisitEdit) over the blurred visit page. Page review (owner, 7 Dec 2026, layout B): the
         patient and the changes so far on the left, the form on the right with the same chips and doctor cards as
         Register visit, and the change count beside Cancel and Save. -->
    <div
        aria-hidden="true"
        inert
        class="pointer-events-none fixed inset-0 overflow-hidden blur-[2px] select-none"
    >
        <VisitDetails :visit="visit" :attendance-copies="[]" backdrop />
    </div>
    <div aria-hidden="true" class="fixed inset-0 z-20 bg-black/30"></div>
    <main
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-visit-title"
        class="relative z-30 mx-auto my-10 flex max-h-[calc(100vh-80px)] w-[min(1000px,calc(100%-32px))] flex-col gap-4 overflow-hidden rounded-[20px] border border-white/65 bg-card/95 px-6 pt-[22px] pb-5 shadow-[0_24px_64px_rgba(0,0,0,0.18),0_2px_8px_rgba(0,0,0,0.06)] backdrop-blur-xl max-sm:rounded-b-none max-sm:px-4"
    >
        <header class="flex shrink-0 items-center gap-3">
            <h1
                id="edit-visit-title"
                class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
            >
                Edit visit
            </h1>
            <Link
                :href="visitUrl"
                aria-label="Close"
                class="ml-auto flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:size-11"
                ><X class="size-4"
            /></Link>
        </header>
        <form
            id="edit-visit-form"
            class="-mx-1 min-h-0 flex-1 overflow-y-auto px-1 lg:grid lg:grid-cols-[250px_minmax(0,1fr)] lg:items-start lg:gap-5"
            @submit.prevent="submit"
        >
            <aside
                aria-label="Visit being edited"
                class="mb-4 grid gap-3 lg:sticky lg:top-0 lg:mb-0 lg:border-r lg:border-border/70 lg:pr-5"
            >
                <div
                    class="rounded-[14px] bg-primary/6 px-3.5 py-3 dark:bg-primary/12"
                >
                    <div class="flex items-center gap-3 lg:block">
                        <span
                            aria-hidden="true"
                            class="flex size-11 shrink-0 items-center justify-center rounded-full bg-primary text-[15px] font-semibold text-primary-foreground lg:mb-2"
                            >{{ initials }}</span
                        >
                        <div class="min-w-0">
                            <p class="truncate font-semibold">
                                {{ visit.patient.fullName }}
                            </p>
                            <p
                                class="font-mono text-[12.5px] text-muted-foreground"
                            >
                                {{ visit.visitNumber }}
                            </p>
                        </div>
                    </div>
                    <p class="mt-2 text-[13px] text-muted-foreground">
                        {{ queueLine }}<br />Registered {{ registeredTime }}
                    </p>
                </div>
                <!-- On a phone the footer already says "No changes yet", so the empty list only shows on a wide screen. -->
                <section
                    aria-live="polite"
                    data-testid="edit-visit-changes"
                    :class="{ 'max-lg:hidden': !changes.length }"
                >
                    <h2 class="text-[14px] font-semibold">Your changes</h2>
                    <p
                        v-if="!changes.length"
                        class="mt-1 text-[13px] text-muted-foreground"
                    >
                        Nothing changed yet.
                    </p>
                    <ul v-else class="mt-1 divide-y divide-border/70">
                        <li
                            v-for="change in changes"
                            :key="change.label"
                            class="py-1.5 text-[13px]"
                        >
                            <span class="font-medium">{{ change.label }}:</span>
                            {{ change.now }}
                            <span
                                class="block text-[12px] text-muted-foreground"
                                >was {{ change.was }}</span
                            >
                        </li>
                    </ul>
                </section>
                <p class="text-[12.5px] text-muted-foreground">
                    The queue number stays the same.
                </p>
            </aside>
            <div class="grid min-w-0 gap-4">
                <fieldset>
                    <legend class="mb-1.5 text-[13px] text-foreground/80">
                        Visit type
                    </legend>
                    <div
                        class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                    >
                        <SlidingPill />
                        <button
                            v-for="(label, value) in visitTypeLabels"
                            :key="value"
                            type="button"
                            :aria-pressed="form.visit_type === value"
                            :class="choiceClass(form.visit_type === value)"
                            @click="form.visit_type = value"
                        >
                            {{ label }}
                        </button>
                    </div>
                </fieldset>
                <!-- Redesign round 2 (owner, 9 Dec 2026, layout B): the same order as Register visit, reason before doctor. -->
                <div class="grid gap-1.5">
                    <span class="text-[13px] text-foreground/80"
                        >Visit reason · up to 5, the first is the main one</span
                    >
                    <VisitReasonPicker
                        v-if="visit.visitReasons.structured.length"
                        chips
                        :chip-limit="4"
                        v-model="form.visit_reason_public_ids"
                        v-model:selected="selectedVisitReasons"
                        :error="errorFor('visit_reason_public_ids')"
                    />
                    <div
                        v-else
                        class="rounded-md border bg-muted/30 px-3 py-2 text-sm"
                    >
                        <p class="whitespace-pre-wrap">
                            {{ visit.visitReasons.legacy ?? 'Not recorded.' }}
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Historical free-text Visit Reason is preserved
                            unchanged.
                        </p>
                    </div>
                </div>
                <div class="grid content-start gap-2">
                    <span
                        id="assigned-doctor-label"
                        class="text-[13px] text-foreground/80"
                        >Doctor
                        <span
                            v-if="form.visit_type === 'otc'"
                            class="text-muted-foreground"
                            >(optional)</span
                        ></span
                    >
                    <div
                        id="assigned-doctor"
                        role="radiogroup"
                        aria-labelledby="assigned-doctor-label"
                        :aria-invalid="!!form.errors.assigned_doctor_user_id"
                        class="grid gap-1.5 sm:grid-cols-2"
                    >
                        <button
                            v-for="option in doctorCards"
                            :key="String(option.value)"
                            type="button"
                            role="radio"
                            :aria-checked="
                                form.assigned_doctor_user_id === option.value
                            "
                            :class="[
                                form.assigned_doctor_user_id === option.value
                                    ? 'bg-primary/8 ring-1 ring-primary ring-inset'
                                    : 'bg-card ring-1 ring-border/70 ring-inset hover:bg-muted/40',
                                option.value === ''
                                    ? 'min-h-11'
                                    : 'min-h-[52px]',
                            ]"
                            class="flex w-full items-center gap-3 rounded-[10px] px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            @click="form.assigned_doctor_user_id = option.value"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold">{{
                                    option.name
                                }}</span>
                                <span
                                    v-if="option.note"
                                    class="text-[12.5px] text-muted-foreground"
                                    >{{ option.note }}</span
                                >
                            </span>
                            <span
                                v-if="option.chip"
                                :class="chipToneClass[option.tone]"
                                class="inline-flex shrink-0 items-center rounded-full px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap"
                                >{{ option.chip }}</span
                            >
                        </button>
                    </div>
                    <InputError
                        :message="errorFor('assigned_doctor_user_id')"
                    />
                </div>
                <div class="flex flex-wrap gap-x-8 gap-y-4">
                    <fieldset>
                        <legend class="mb-1.5 text-[13px] text-foreground/80">
                            Coverage
                        </legend>
                        <div
                            class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                        >
                            <SlidingPill />
                            <button
                                v-for="(label, value) in coverageLabels"
                                :key="value"
                                type="button"
                                :aria-pressed="form.coverage_type === value"
                                :class="
                                    choiceClass(form.coverage_type === value)
                                "
                                @click="form.coverage_type = value"
                            >
                                {{ label }}
                            </button>
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend class="mb-1.5 text-[13px] text-foreground/80">
                            Priority
                        </legend>
                        <div
                            class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                        >
                            <SlidingPill />
                            <button
                                v-for="(label, value) in priorityLabels"
                                :key="value"
                                type="button"
                                :aria-pressed="form.priority === value"
                                :class="choiceClass(form.priority === value)"
                                @click="form.priority = value"
                            >
                                {{ label }}
                            </button>
                        </div>
                    </fieldset>
                </div>
                <div
                    v-if="form.coverage_type === 'panel'"
                    class="grid gap-4 md:grid-cols-2 md:items-start"
                >
                    <label
                        class="grid min-w-0 content-start gap-1"
                        for="panel-id"
                        ><span class="text-[13px] text-foreground/80"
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
                        ><span class="text-[13px] text-foreground/80"
                            >Member or staff reference</span
                        ><input
                            id="coverage-member-reference"
                            v-model="form.coverage_member_reference"
                            autocomplete="off"
                            class="h-10 w-full rounded-md border border-foreground/30 bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:h-11" /><InputError
                            :message="errorFor('coverage_member_reference')"
                    /></label>
                    <label
                        class="grid gap-1 md:col-span-2"
                        for="coverage-panel-note"
                    >
                        <span class="text-[13px] text-foreground/80"
                            >Panel note (optional)</span
                        >
                        <textarea
                            id="coverage-panel-note"
                            aria-label="Panel note (optional)"
                            aria-describedby="coverage-panel-note-count"
                            v-model="form.coverage_panel_note"
                            rows="2"
                            maxlength="500"
                            class="w-full resize-y rounded-md border border-foreground/30 bg-background px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            data-testid="registration-panel-note"
                        />
                        <span
                            id="coverage-panel-note-count"
                            class="text-xs text-muted-foreground"
                            >{{ form.coverage_panel_note.length }} / 500</span
                        >
                        <InputError
                            :message="
                                errorFor('coverage_panel_note') ||
                                errorFor('panel_note_idempotency_key')
                            "
                        />
                    </label>
                </div>
            </div>
        </form>
        <InputError
            :message="
                errorFor('expected_branch_id') ||
                errorFor('lock_version') ||
                errorFor('queue_lock_version') ||
                errorFor('queue')
            "
        />
        <footer
            class="flex shrink-0 flex-wrap items-center gap-3 border-t border-border/70 pt-4"
            data-testid="edit-visit-summary"
        >
            <!-- Redesign round 2 (owner, 9 Dec 2026, layout B): the changes and Save visit in the dark island. -->
            <Button
                variant="ghost"
                size="lg"
                as-child
                class="ml-auto rounded-full bg-muted hover:bg-muted/70"
                ><Link :href="visitUrl">Cancel</Link></Button
            >
            <div
                class="flex max-w-full items-center gap-3 rounded-[26px] bg-[#1c1c1e] py-1 pr-1 pl-4 text-[13px] text-[#f5f5f7] shadow-[0_8px_24px_rgba(0,0,0,0.18)] ring-1 ring-white/10 max-sm:w-full max-sm:justify-between dark:bg-[#2c2c2e]"
                data-testid="edit-visit-island"
            >
                <p class="whitespace-nowrap">
                    <template v-if="changes.length">
                        {{ changes.length }}
                        {{ changes.length === 1 ? 'change' : 'changes' }} ·
                        <button
                            type="button"
                            class="font-medium text-[#64b5ff] underline-offset-2 hover:underline focus-visible:ring-2 focus-visible:ring-white/60 focus-visible:outline-none"
                            @click="undoAll"
                        >
                            Undo all
                        </button>
                    </template>
                    <span v-else class="text-white/60">No changes yet</span>
                </p>
                <Button
                    type="submit"
                    form="edit-visit-form"
                    size="lg"
                    class="min-h-11 rounded-full lg:min-h-9"
                    :disabled="form.processing"
                    >Save visit</Button
                >
            </div>
        </footer>
    </main>
</template>
