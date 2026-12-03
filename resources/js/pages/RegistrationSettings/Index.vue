<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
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
];
const requirementsDirty = computed(
    () =>
        form.require_date_of_birth !== props.requirements.requireDateOfBirth ||
        form.require_nationality !== props.requirements.requireNationality ||
        form.require_email !== props.requirements.requireEmail ||
        form.require_address !== props.requirements.requireAddress,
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
</script>

<template>
    <Head title="Registration settings" />
    <PageFrame width="narrow">
        <nav
            aria-label="Clinic settings"
            class="inline-flex max-w-full [scrollbar-width:none] items-center gap-0.5 self-start overflow-x-auto rounded-full bg-muted p-[3px] [&>*]:shrink-0 [&>*]:whitespace-nowrap"
        >
            <span
                aria-current="page"
                class="flex min-h-11 items-center rounded-full bg-card px-4 text-[13px] font-semibold text-foreground shadow-card lg:min-h-8"
                >Registration settings</span
            >
            <Link
                href="/consultation-settings"
                class="flex min-h-11 items-center rounded-full px-4 text-[13px] font-medium text-foreground hover:bg-card/60 lg:min-h-8"
                >Consultation settings</Link
            >
            <Link
                href="/consultation-settings/phrases"
                class="flex min-h-11 items-center rounded-full px-4 text-[13px] font-medium text-foreground hover:bg-card/60 lg:min-h-8"
                >Prescribing phrases</Link
            >
            <Link
                v-if="canCheckoutSettings"
                href="/checkout-settings"
                class="flex min-h-11 items-center rounded-full px-4 text-[13px] font-medium text-foreground hover:bg-card/60 lg:min-h-8"
                >Panel Setup</Link
            >
            <span
                v-else
                aria-disabled="true"
                class="flex min-h-11 items-center rounded-full px-4 text-[13px] font-medium text-muted-foreground lg:min-h-8"
                >Panel Setup</span
            >
        </nav>
        <nav
            aria-label="Breadcrumb"
            class="-mb-3 flex flex-wrap gap-2 text-[13px] text-muted-foreground"
        >
            <Link
                href="/clinic-management"
                class="min-h-11 rounded py-3 text-link hover:underline focus-visible:outline-2 lg:min-h-0 lg:py-0"
                >Clinic Management</Link
            ><span aria-hidden="true">/</span
            ><span class="font-semibold text-foreground"
                >Registration settings</span
            >
        </nav>
        <PageHeader title="Registration settings">
            <template #description>
                These settings apply to new patient registration across the
                organisation. Existing patient records and visits are unchanged.
            </template>
            <template #actions>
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
                        form.processing ? 'Saving…' : 'Save requirements'
                    }}</Button
                >
            </template>
        </PageHeader>
        <form
            id="registration-settings-form"
            class="space-y-5"
            novalidate
            @submit.prevent="submit"
        >
            <section class="grid gap-2">
                <h2
                    class="px-1.5 text-[13px] font-medium text-muted-foreground"
                >
                    Required by system
                </h2>
                <div class="rounded-[14px] border bg-card px-4">
                    <div
                        v-for="row in [
                            { label: 'Name', note: 'Required by system' },
                            {
                                label: 'Phone number',
                                note: 'Required by system',
                            },
                            {
                                label: 'NRIC/Passport',
                                note: 'Required by system',
                            },
                            {
                                label: 'Gender',
                                note: 'Required; Unknown allowed',
                            },
                        ]"
                        :key="row.label"
                        class="flex min-h-[52px] items-center justify-between gap-4 border-b last:border-b-0"
                    >
                        <span class="text-sm">{{ row.label }}</span>
                        <span
                            class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold text-muted-foreground"
                            >{{ row.note }}</span
                        >
                    </div>
                </div>
            </section>
            <section class="grid gap-2">
                <h2
                    class="px-1.5 text-[13px] font-medium text-muted-foreground"
                >
                    Choose which details are required in patient registration
                </h2>
                <div class="rounded-[14px] border bg-card px-4">
                    <div
                        v-for="choice in choices"
                        :key="choice.key"
                        class="flex min-h-[68px] items-center justify-between gap-4 border-b py-2 last:border-b-0"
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
                                        form[choice.key] ? 'success' : 'neutral'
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
            </section>
            <section class="grid gap-2">
                <h2
                    class="px-1.5 text-[13px] font-medium text-muted-foreground"
                >
                    Where these apply
                </h2>
                <div class="rounded-[14px] border bg-card px-4">
                    <div
                        v-for="row in [
                            {
                                k: 'Public QR check-in form',
                                v: 'New submissions only',
                            },
                            {
                                k: 'Registration · Quick create',
                                v: 'New patients only',
                            },
                            {
                                k: 'Patients · Create patient',
                                v: 'New patients only',
                            },
                        ]"
                        :key="row.k"
                        class="flex min-h-[52px] items-center justify-between gap-4 border-b text-sm last:border-b-0"
                    >
                        <span>{{ row.k }}</span>
                        <span class="text-right text-muted-foreground">{{
                            row.v
                        }}</span>
                    </div>
                </div>
            </section>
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
                    form.errors.lock_version || form.errors.expected_branch_id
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
        <section
            v-if="autoAssign?.canManage"
            aria-labelledby="auto-assign-heading"
            class="grid gap-2"
        >
            <h2
                id="auto-assign-heading"
                class="px-1.5 text-[13px] font-medium text-muted-foreground"
            >
                Assign the doctor automatically
                <span class="font-normal">({{ autoAssign.branchName }})</span>
            </h2>
            <form
                class="space-y-3 rounded-[14px] border bg-card p-4"
                novalidate
                @submit.prevent="saveAuto"
            >
                <p class="text-[12.5px] text-muted-foreground">
                    When this is on, a visit registered without a doctor goes to
                    the next free doctor on today's roster. The CA can still
                    choose a doctor, with a reason. It is off by default.
                </p>
                <div class="flex min-h-11 items-center justify-between gap-3">
                    <span class="text-sm"
                        >Assign the doctor automatically at this branch</span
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
                    variant="outline"
                    :disabled="autoForm.processing"
                    class="min-h-11 lg:min-h-9"
                    >Save doctor assignment</Button
                >
            </form>
        </section>
    </PageFrame>
</template>
