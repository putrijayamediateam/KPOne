<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import ClinicSettingsTabs from '@/components/settings/ClinicSettingsTabs.vue';
import { Button } from '@/components/ui/button';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
import { Switch } from '@/components/ui/switch';

const props = defineProps<{
    branchId: number;
    canCheckoutSettings: boolean;
    requirements: {
        requireDateOfBirth: boolean;
        requireNationality: boolean;
        requireEmail: boolean;
        requireAddress: boolean;
        requireEmergencyContact: boolean;
        lockVersion: number;
    };
    // AUTO-1: shown only to the Director (registration.auto_assign.manage.branch).
    autoAssign?: {
        canManage: boolean;
        enabled: boolean;
        lockVersion: number;
        branchName: string | null;
    } | null;
}>();
const saved = ref(false);
const autoForm = useForm({
    expected_branch_id: props.branchId,
    enabled: props.autoAssign?.enabled ?? false,
    lock_version: props.autoAssign?.lockVersion ?? 0,
});
// An unsaved change to the switch is never lost silently: it shows a cue, and leaving the page asks first.
const autoDirty = computed(
    () => autoForm.enabled !== (props.autoAssign?.enabled ?? false),
);
const warnBeforeUnload = (event: BeforeUnloadEvent) => {
    if (autoDirty.value) {
        event.preventDefault();
    }
};
window.addEventListener('beforeunload', warnBeforeUnload);
const removeVisitGuard = router.on('before', () =>
    autoDirty.value && !autoForm.processing
        ? window.confirm(
              'You have an unsaved change to automatic doctor assignment. Leave without saving?',
          )
        : undefined,
);
onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', warnBeforeUnload);
    removeVisitGuard();
});
const saveAuto = () =>
    autoForm.post('/registration-settings/auto-assign', {
        preserveScroll: true,
        onSuccess: () => {
            autoForm.lock_version = props.autoAssign?.lockVersion ?? 0;
            autoForm.enabled = props.autoAssign?.enabled ?? false;
        },
    });
const form = useForm({
    expected_branch_id: props.branchId,
    lock_version: props.requirements.lockVersion,
    idempotency_key: crypto.randomUUID(),
    require_date_of_birth: props.requirements.requireDateOfBirth,
    require_nationality: props.requirements.requireNationality,
    require_email: props.requirements.requireEmail,
    require_address: props.requirements.requireAddress,
    require_emergency_contact: props.requirements.requireEmergencyContact,
});
watch(
    () => props.branchId,
    () => reloadLatest(),
);
const reloadLatest = () =>
    router.reload({
        onSuccess: () => {
            form.expected_branch_id = props.branchId;
            form.lock_version = props.requirements.lockVersion;
            form.require_date_of_birth = props.requirements.requireDateOfBirth;
            form.require_nationality = props.requirements.requireNationality;
            form.require_email = props.requirements.requireEmail;
            form.require_address = props.requirements.requireAddress;
            form.require_emergency_contact =
                props.requirements.requireEmergencyContact;
            form.idempotency_key = crypto.randomUUID();
            form.clearErrors();
            saved.value = false;
        },
    });
const choices = [
    {
        key: 'require_date_of_birth' as const,
        label: 'Date of birth',
        help: 'Required for new staff-created patients when selected. Public QR always requires date of birth for the minor and guardian check.',
    },
    {
        key: 'require_nationality' as const,
        label: 'Nationality',
        help: 'Applies to new Patient creation, Quick create and public QR intake.',
    },
    {
        key: 'require_email' as const,
        label: 'Email',
        help: 'Applies to new Patient creation, Quick create and public QR intake.',
    },
    {
        key: 'require_address' as const,
        label: 'Address',
        help: 'Requires line 1, city, state, postcode and country. Line 2 stays optional.',
    },
    // EC-1 (owner, 14 Dec 2026): the clinic decides whether a first-time patient must give an emergency contact.
    {
        key: 'require_emergency_contact' as const,
        label: 'Emergency contact',
        help: 'Name, relation and phone, asked of new patients on Create patient. Existing patients are unchanged.',
    },
];
const requirementsDirty = computed(
    () =>
        form.require_date_of_birth !== props.requirements.requireDateOfBirth ||
        form.require_nationality !== props.requirements.requireNationality ||
        form.require_email !== props.requirements.requireEmail ||
        form.require_address !== props.requirements.requireAddress ||
        form.require_emergency_contact !==
            props.requirements.requireEmergencyContact,
);
const errorFor = (key: string) => (form.errors as Record<string, string>)[key];
const submit = () => {
    saved.value = false;
    form.post('/registration-settings', {
        preserveScroll: true,
        onSuccess: () => {
            form.lock_version = props.requirements.lockVersion;
            form.idempotency_key = crypto.randomUUID();
            saved.value = true;
        },
    });
};
// Page review (owner pick C, 9 Dec 2026): sections on the left, the switches in the middle and the fixed facts on the right.
const section = ref<'details' | 'doctor'>('details');
const sections = computed(() => [
    { key: 'details' as const, label: 'Patient details' },
    ...(props.autoAssign?.canManage
        ? [{ key: 'doctor' as const, label: 'Doctor assignment' }]
        : []),
]);
const fixedRows = [
    { label: 'Name', note: 'Required by system' },
    { label: 'Phone number', note: 'Required by system' },
    { label: 'NRIC/Passport', note: 'Required by system' },
    { label: 'Gender', note: 'Required; Unknown allowed' },
];
const appliesTo = [
    { k: 'Public QR check-in form', v: 'New submissions only' },
    { k: 'Registration · Quick create', v: 'New patients only' },
    { k: 'Patients · Create patient', v: 'New patients only' },
];
const chosenCount = computed(
    () => choices.filter((choice) => form[choice.key]).length,
);
const cardClass =
    'min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';
</script>

<template>
    <Head title="Registration settings" />
    <PageFrame>
        <PageHeader title="Registration settings">
            <template #back>
                <BackLink href="/clinic-management" label="Clinic Management" />
            </template>
            <template #description>
                These settings apply to new patient registration across the
                organisation. Existing patient records and visits are unchanged.
            </template>
        </PageHeader>
        <ClinicSettingsTabs current="registration" />
        <div
            class="grid min-w-0 items-start gap-4 lg:grid-cols-[240px_minmax(0,1fr)] xl:grid-cols-[240px_minmax(0,1fr)_320px]"
        >
            <nav
                aria-label="Registration settings sections"
                class="flex min-w-0 [scrollbar-width:none] gap-1 overflow-x-auto rounded-2xl bg-card p-2 shadow-card lg:col-start-1 lg:row-span-2 lg:row-start-1 lg:flex-col lg:overflow-visible lg:p-3 dark:ring-1 dark:ring-white/5"
            >
                <button
                    v-for="item in sections"
                    :key="item.key"
                    type="button"
                    :aria-current="section === item.key ? 'true' : undefined"
                    :class="[
                        'flex min-h-11 shrink-0 items-center gap-2 rounded-[10px] px-3 text-left text-sm whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10',
                        section === item.key
                            ? 'bg-primary/10 font-semibold text-link'
                            : 'text-foreground hover:bg-muted',
                    ]"
                    @click="section = item.key"
                >
                    <span class="flex-1">{{ item.label }}</span>
                    <span
                        v-if="
                            (item.key === 'details' && requirementsDirty) ||
                            (item.key === 'doctor' && autoDirty)
                        "
                        class="size-2 rounded-full bg-warning"
                        aria-label="Unsaved change"
                    />
                </button>
            </nav>

            <div
                v-show="section === 'details'"
                class="flex min-w-0 flex-col gap-4 lg:col-start-2 lg:row-start-1"
            >
                <div
                    class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                    data-test="registration-top-card"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <p class="text-[17px] font-semibold">
                            <span class="tabular-nums">{{
                                fixedRows.length + chosenCount
                            }}</span>
                            of
                            {{ fixedRows.length + choices.length }} details
                            required
                        </p>
                        <div class="flex items-center gap-3">
                            <span
                                v-if="requirementsDirty"
                                role="status"
                                class="text-[12.5px] text-muted-foreground"
                                >Unsaved changes</span
                            >
                            <Button
                                type="submit"
                                form="registration-settings-form"
                                class="min-h-11 lg:min-h-9"
                                :disabled="form.processing"
                                >{{
                                    form.processing
                                        ? 'Saving…'
                                        : 'Save requirements'
                                }}</Button
                            >
                        </div>
                    </div>
                    <ul
                        class="mt-3 grid grid-cols-3 gap-3"
                        aria-label="Required details"
                    >
                        <li class="rounded-xl bg-card/70 p-3">
                            <span
                                class="block text-xl font-semibold tabular-nums"
                                >{{ fixedRows.length }}</span
                            >
                            <span class="text-[13px] text-muted-foreground"
                                >Always required</span
                            >
                        </li>
                        <li class="rounded-xl bg-card/70 p-3">
                            <span
                                class="block text-xl font-semibold tabular-nums"
                                >{{ chosenCount }}</span
                            >
                            <span class="text-[13px] text-muted-foreground"
                                >Required by you</span
                            >
                        </li>
                        <li class="rounded-xl bg-card/70 p-3">
                            <span
                                class="block text-xl font-semibold tabular-nums"
                                >{{ choices.length - chosenCount }}</span
                            >
                            <span class="text-[13px] text-muted-foreground"
                                >Optional</span
                            >
                        </li>
                    </ul>
                </div>
                <form
                    id="registration-settings-form"
                    :class="cardClass"
                    class="space-y-3"
                    novalidate
                    @submit.prevent="submit"
                >
                    <h2 class="text-[17px] font-semibold">
                        Choose which details are required in patient
                        registration
                    </h2>
                    <div class="divide-y">
                        <div
                            v-for="choice in choices"
                            :key="choice.key"
                            class="flex min-h-[68px] items-center justify-between gap-4 py-2"
                        >
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-medium">{{
                                        choice.label
                                    }}</span>
                                    <StatusBadge
                                        :status="
                                            form[choice.key]
                                                ? 'required'
                                                : 'optional'
                                        "
                                        :label="
                                            form[choice.key]
                                                ? 'Required'
                                                : 'Optional'
                                        "
                                        :tone="
                                            form[choice.key]
                                                ? 'success'
                                                : 'neutral'
                                        "
                                    />
                                </div>
                                <p
                                    :id="`${choice.key}-help`"
                                    class="text-[12.5px] text-muted-foreground"
                                >
                                    {{ choice.help }}
                                </p>
                            </div>
                            <Switch
                                :model-value="form[choice.key]"
                                :label="`${choice.label} required`"
                                hide-word
                                @update:model-value="form[choice.key] = $event"
                            />
                        </div>
                    </div>
                    <InputError
                        :message="
                            form.errors.lock_version ||
                            errorFor('settings') ||
                            form.errors.expected_branch_id ||
                            form.errors.idempotency_key ||
                            form.errors.require_date_of_birth ||
                            form.errors.require_nationality ||
                            form.errors.require_email ||
                            form.errors.require_address
                        "
                    />
                    <Button
                        v-if="
                            form.errors.lock_version ||
                            form.errors.expected_branch_id
                        "
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="reloadLatest"
                        >Reload latest settings</Button
                    >
                    <p v-if="saved" role="status" class="text-sm">
                        Registration settings saved.
                    </p>
                </form>
            </div>

            <div
                v-show="section === 'details'"
                class="grid min-w-0 gap-4 lg:col-start-2 xl:col-start-3 xl:row-start-1"
            >
                <section :class="cardClass" aria-labelledby="fixed-heading">
                    <h2 id="fixed-heading" class="text-[15px] font-semibold">
                        Always required
                    </h2>
                    <ul class="mt-2 divide-y text-sm">
                        <li
                            v-for="row in fixedRows"
                            :key="row.label"
                            class="flex items-center justify-between gap-3 py-2"
                        >
                            <span>{{ row.label }}</span>
                            <span
                                class="text-right text-[12.5px] text-muted-foreground"
                                >{{ row.note }}</span
                            >
                        </li>
                    </ul>
                </section>
                <section :class="cardClass" aria-labelledby="applies-heading">
                    <h2 id="applies-heading" class="text-[15px] font-semibold">
                        Where these apply
                    </h2>
                    <ul class="mt-2 divide-y text-sm">
                        <li
                            v-for="row in appliesTo"
                            :key="row.k"
                            class="grid gap-0.5 py-2"
                        >
                            <span>{{ row.k }}</span>
                            <span class="text-[12.5px] text-muted-foreground">{{
                                row.v
                            }}</span>
                        </li>
                    </ul>
                </section>
            </div>

            <section
                v-if="autoAssign?.canManage"
                v-show="section === 'doctor'"
                aria-labelledby="auto-assign-heading"
                class="min-w-0 lg:col-start-2 lg:row-start-1 xl:col-end-4"
            >
                <form
                    :class="cardClass"
                    class="space-y-3"
                    novalidate
                    @submit.prevent="saveAuto"
                >
                    <h2
                        id="auto-assign-heading"
                        class="text-[17px] font-semibold"
                    >
                        Assign the doctor automatically
                        <span class="font-normal text-muted-foreground"
                            >({{ autoAssign.branchName }})</span
                        >
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        When this is on, a visit registered without a doctor
                        goes to the next free doctor on today's roster. The CA
                        can still choose a doctor, with a reason. It is off by
                        default.
                    </p>
                    <div
                        class="flex min-h-11 items-center justify-between gap-3"
                    >
                        <span class="text-sm font-medium"
                            >Assign the doctor automatically at this
                            branch</span
                        >
                        <Switch
                            :model-value="autoForm.enabled"
                            label="Assign the doctor automatically at this branch"
                            hide-word
                            @update:model-value="autoForm.enabled = $event"
                        />
                    </div>
                    <p
                        v-if="autoDirty"
                        role="status"
                        class="text-xs font-medium text-warning-strong"
                    >
                        Unsaved change. Press Save to keep it.
                    </p>
                    <InputError :message="autoForm.errors.lock_version" />
                    <Button
                        type="submit"
                        :disabled="autoForm.processing"
                        class="min-h-11 lg:min-h-9"
                        >Save doctor assignment</Button
                    >
                </form>
            </section>
        </div>
    </PageFrame>
</template>
