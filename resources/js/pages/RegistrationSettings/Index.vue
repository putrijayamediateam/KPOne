<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import SettingsFrame from '@/components/settings/SettingsFrame.vue';
import { Button } from '@/components/ui/button';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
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
// Rebuild page 12 (owner, 22 Dec 2026): the prototype's Required details table. "Make required" / "Make optional"
// saves at once, with the same lock version and retry key as before.
const toggle = (key: (typeof choices)[number]['key']) => {
    form[key] = !form[key];
    submit();
};
// The prototype's Turn on / Turn off saves the switch at once.
const toggleAuto = () => {
    autoForm.enabled = !(props.autoAssign?.enabled ?? false);
    saveAuto();
};
const autoTiles = computed(() => [
    { k: 'Status', v: props.autoAssign?.enabled ? 'On' : 'Off' },
    {
        k: 'How',
        v: "Next free doctor on today's roster; if every doctor is busy, one of them",
    },
    { k: 'Where this applies', v: 'Register visit and Accept a check-in' },
    { k: 'Branch', v: props.autoAssign?.branchName ?? '' },
]);
const cardClass =
    'min-w-0 rounded-[18px] bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5';
</script>

<template>
    <Head title="Registration settings" />
    <PageFrame width="default">
        <SettingsFrame current="registration" />
        <div class="grid min-w-0 items-start gap-4 lg:grid-cols-2">
            <form
                id="registration-settings-form"
                :class="cardClass"
                novalidate
                data-test="registration-top-card"
                @submit.prevent="submit"
            >
                <h2 class="text-[15px] font-bold">Required details</h2>
                <p class="mt-0.5 text-[12px] text-muted-foreground">
                    Always required by KPJaya, or required by you
                </p>
                <table class="mt-3 w-full text-[13px]">
                    <thead>
                        <tr
                            class="border-b border-black/10 text-left text-[12px] text-[#6e6e73] dark:border-white/10 dark:text-zinc-400"
                        >
                            <th class="px-2.5 py-2 font-semibold">Detail</th>
                            <th class="px-2.5 py-2 font-semibold">Rule</th>
                            <th class="px-2.5 py-2">
                                <span class="sr-only">Change</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in fixedRows"
                            :key="row.label"
                            class="border-b border-black/5 dark:border-white/5"
                        >
                            <td class="px-2.5 py-3 text-[14px] font-bold">
                                {{ row.label }}
                            </td>
                            <td class="px-2.5 py-3">
                                <span
                                    class="rounded-full bg-black/[0.06] px-2 py-0.5 text-[12px] font-bold text-[#3a3a3c] dark:bg-white/10 dark:text-zinc-300"
                                    >Always required</span
                                ><span
                                    v-if="row.note !== 'Required by system'"
                                    class="ml-1.5 text-[12px] text-muted-foreground"
                                    >{{
                                        row.note.replace('Required; ', '')
                                    }}</span
                                >
                                <span class="sr-only">{{ row.note }}</span>
                            </td>
                            <td />
                        </tr>
                        <tr
                            v-for="choice in choices"
                            :key="choice.key"
                            class="border-b border-black/5 last:border-0 dark:border-white/5"
                        >
                            <td class="px-2.5 py-3">
                                <span
                                    class="text-[14px] font-bold"
                                    :title="choice.help"
                                    >{{ choice.label }}</span
                                >
                                <span
                                    :id="`${choice.key}-help`"
                                    class="sr-only"
                                    >{{ choice.help }}</span
                                >
                            </td>
                            <td class="px-2.5 py-3">
                                <span
                                    class="rounded-full px-2 py-0.5 text-[12px] font-bold"
                                    :class="
                                        form[choice.key]
                                            ? 'bg-[#e8f0fe] text-[#006ae0] dark:bg-blue-500/15 dark:text-blue-300'
                                            : 'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300'
                                    "
                                    >{{
                                        form[choice.key]
                                            ? 'Required by you'
                                            : 'Optional'
                                    }}</span
                                >
                            </td>
                            <td class="px-2.5 py-3 text-right">
                                <button
                                    type="button"
                                    class="text-[13px] font-bold text-[#006ae0] hover:underline disabled:opacity-50 dark:text-blue-300"
                                    :aria-describedby="`${choice.key}-help`"
                                    :disabled="form.processing"
                                    @click="toggle(choice.key)"
                                >
                                    {{
                                        form[choice.key]
                                            ? 'Make optional'
                                            : 'Make required'
                                    }}<span class="sr-only">
                                        : {{ choice.label }}</span
                                    >
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p class="mt-3 text-[12px] text-muted-foreground">
                    Applies to new patients only:
                    {{ appliesTo.map((row) => row.k).join(', ') }}. Existing
                    patient records and visits are unchanged.
                </p>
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
                    class="mt-2"
                    @click="reloadLatest"
                    >Reload latest settings</Button
                >
                <p
                    v-if="requirementsDirty && !form.processing"
                    class="mt-2 text-xs font-medium text-warning-strong"
                >
                    Not saved yet.
                </p>
                <p v-if="saved" role="status" class="mt-2 text-[13px]">
                    Registration settings saved.
                </p>
            </form>
            <section
                v-if="autoAssign?.canManage"
                :class="cardClass"
                aria-labelledby="auto-assign-heading"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2
                            id="auto-assign-heading"
                            class="text-[15px] font-bold"
                        >
                            Doctor assignment
                        </h2>
                        <p class="mt-0.5 text-[12px] text-muted-foreground">
                            Assign the doctor automatically at this branch
                            (Director switch). It is off by default.
                        </p>
                    </div>
                    <Button
                        type="button"
                        class="h-9 rounded-full px-4 text-[13px] font-bold"
                        :disabled="autoForm.processing"
                        data-testid="auto-assign-toggle"
                        @click="toggleAuto"
                        >{{
                            autoAssign.enabled ? 'Turn off' : 'Turn on'
                        }}</Button
                    >
                </div>
                <dl class="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                    <div
                        v-for="tile in autoTiles"
                        :key="tile.k"
                        class="min-w-0 rounded-[12px] bg-black/[0.04] px-2.5 py-2 dark:bg-white/[0.06]"
                    >
                        <dt
                            class="text-[12px] text-[#6e6e73] dark:text-zinc-400"
                        >
                            {{ tile.k }}
                        </dt>
                        <dd class="mt-0.5 text-[14px] font-bold break-words">
                            {{ tile.v }}
                        </dd>
                    </div>
                </dl>
                <p
                    v-if="autoDirty && !autoForm.processing"
                    role="status"
                    class="mt-2 text-xs font-medium text-warning-strong"
                >
                    Unsaved change. Press Save to keep it.
                </p>
                <InputError :message="autoForm.errors.lock_version" />
            </section>
        </div>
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
