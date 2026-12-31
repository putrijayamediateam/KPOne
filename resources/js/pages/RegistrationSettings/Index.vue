<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import CheckInLinks from '@/components/settings/CheckInLinks.vue';
import type { CheckInLink } from '@/components/settings/CheckInLinks.vue';
import SettingsFrame from '@/components/settings/SettingsFrame.vue';
import { Button } from '@/components/ui/button';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { Switch } from '@/components/ui/switch';
import { useHeldVisit } from '@/composables/useLeaveGuard';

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
    // Only for a person who may manage check-in links.
    checkIn?: {
        links: CheckInLink[];
        branches: Array<{ id: number; name: string }>;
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
const { asking, leave, stop } = useHeldVisit(
    () => autoDirty.value && !autoForm.processing,
);
onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', warnBeforeUnload);
    stop();
});
const saveAuto = () =>
    autoForm.post('/registration-settings/auto-assign', {
        preserveScroll: true,
        onSuccess: () => {
            autoForm.lock_version = props.autoAssign?.lockVersion ?? 0;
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
const fixedRows = [
    { label: 'Name', note: 'Required by system' },
    { label: 'Phone number', note: 'Required by system' },
    { label: 'NRIC/Passport', note: 'Required by system' },
    { label: 'Gender', note: 'Required; Unknown allowed' },
];
// Rebuild page 12 (owner, 22 Dec 2026): the prototype's Required details table. "Make required" / "Make optional"
// saves at once, with the same lock version and retry key as before.
const toggle = (key: (typeof choices)[number]['key']) => {
    form[key] = !form[key];
    submit();
};
// The prototype's Turn on / Turn off saves the switch at once.
const toggleAuto = () => {
    autoForm.enabled = !autoForm.enabled;
    saveAuto();
};
</script>

<template>
    <Head title="Registration settings" />
    <PageFrame width="default">
        <SettingsFrame current="registration" />
        <section
            v-if="autoAssign?.canManage"
            class="flex min-w-0 items-center justify-between gap-4 rounded-2xl bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="auto-assign-heading"
        >
            <div class="min-w-0">
                <h2 id="auto-assign-heading" class="text-[17px] font-semibold">
                    Doctor assignment
                </h2>
                <p class="text-[13px] text-muted-foreground">
                    {{ autoAssign.branchName }} · Next free doctor on today's
                    roster
                </p>
            </div>
            <Switch
                :model-value="autoForm.enabled"
                label="Doctor assignment"
                :disabled="autoForm.processing"
                data-testid="auto-assign-toggle"
                @update:model-value="toggleAuto"
            />
            <InputError :message="autoForm.errors.lock_version" />
        </section>
        <form
            id="registration-settings-form"
            class="w-full max-w-none! min-w-0 rounded-2xl bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5"
            novalidate
            data-test="registration-top-card"
            @submit.prevent="submit"
        >
            <h2 class="mb-1 text-[17px] font-semibold">
                Required details for new patients
            </h2>
            <div class="gap-x-10 lg:columns-2 [&>div]:break-inside-avoid">
                <div
                    v-for="row in fixedRows"
                    :key="row.label"
                    class="flex min-h-12 items-center justify-between gap-3 border-b text-[14px]"
                >
                    <span class="font-medium">{{ row.label }}</span
                    ><span class="text-muted-foreground">{{
                        row.note === 'Required by system'
                            ? 'Always required'
                            : 'Always required, Unknown allowed'
                    }}</span>
                </div>
                <div
                    v-for="choice in choices"
                    :key="choice.key"
                    class="flex min-h-12 items-center justify-between gap-3 border-b text-[14px] last:border-b-0"
                >
                    <span class="font-medium" :title="choice.help">{{
                        choice.label
                    }}</span
                    ><Switch
                        class="flex-row-reverse"
                        :model-value="form[choice.key]"
                        :label="`${choice.label} required`"
                        on-word="Required"
                        off-word="Optional"
                        :disabled="form.processing"
                        @update:model-value="toggle(choice.key)"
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
                    form.errors.lock_version || form.errors.expected_branch_id
                "
                type="button"
                variant="outline"
                class="mt-2"
                @click="reloadLatest"
                >Reload latest settings</Button
            >
        </form>
        <CheckInLinks
            v-if="checkIn"
            class="mt-4"
            heading="Check-in QR links"
            :links="checkIn.links"
            :branches="checkIn.branches"
        />
        <OperationalConfirmDialog
            v-model:open="asking"
            title="Leave without saving?"
            description="Your change will be lost."
            :hero="{
                label: 'Not saved yet',
                value: 'Automatic doctor assignment',
                detail: autoAssign?.branchName,
            }"
            confirm-label="Leave without saving"
            cancel-label="Stay here"
            destructive
            @confirm="leave"
        />
    </PageFrame>
</template>
