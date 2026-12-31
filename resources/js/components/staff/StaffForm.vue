<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { OperationalSelect } from '@/components/ui/select';
import { OperationalTabs } from '@/components/ui/tabs';
import { formatRoleLabel } from '@/lib/displayLabels';
import type { StaffAssignment, StaffDetail, StaffOptions } from '@/types';

/** Every staff form as the blue-card pop-up: new staff, edit profile, roles, branch access. */
const props = defineProps<{
    mode: 'create' | 'edit' | 'roles' | 'branch';
    person?: StaffDetail | null;
    assignment?: StaffAssignment | null;
    options: StaffOptions;
    today: string;
}>();
const emit = defineEmits<{ close: []; saved: [] }>();
const p = props.mode === 'create' ? null : props.person;
const a = props.assignment;
const blank = (primary = false) => ({
    branch_id: '',
    assignment_type: 'permanent',
    is_primary: primary,
    valid_from: props.today,
    valid_until: '',
});
const form = useForm({
    name: p?.name ?? '',
    email: p?.email ?? '',
    staff_number: p?.staffNumber ?? '',
    job_title: p?.jobTitle ?? '',
    department_id: String(p?.departmentId ?? ''),
    credential_strategy: 'google_only',
    password: '',
    password_confirmation: '',
    is_active: true,
    roles: [...(p?.roles ?? [])],
    assignments: [blank(true)],
    // One branch's access (mode branch).
    ...(a
        ? {
              branch_id: String(a.branch.id),
              assignment_type: a.assignmentType,
              is_primary: a.isPrimary,
              valid_from: a.validFrom,
              valid_until: a.validUntil ?? '',
          }
        : blank()),
});
type Field = keyof ReturnType<typeof form.data>;
const PROFILE: Field[] = [
    'name',
    'email',
    'staff_number',
    'job_title',
    'department_id',
];
// Each form sends only its own fields.
const SENDS: Record<typeof props.mode, Field[]> = {
    create: [
        ...PROFILE,
        'credential_strategy',
        'password',
        'password_confirmation',
        'is_active',
        'roles',
        'assignments',
    ],
    edit: PROFILE,
    roles: ['roles'],
    branch: [
        'branch_id',
        'assignment_type',
        'is_primary',
        'valid_from',
        'valid_until',
    ],
};
const err = (key: string) =>
    (form.errors as Record<string, string | undefined>)[key];
const departments = computed(() => [
    { value: '', label: 'Select department' },
    ...props.options.departments.map((d) => ({
        value: String(d.id),
        label: d.name,
    })),
]);
const branches = computed(() => [
    { value: '', label: 'Select branch' },
    ...props.options.branches.map((b) => ({
        value: String(b.id),
        label: b.name,
    })),
]);
const TYPES = [
    { value: 'permanent', label: 'Permanent' },
    { value: 'temporary', label: 'Temporary' },
];
const SIGN = [
    { value: 'google_only', label: 'Google' },
    { value: 'password', label: 'Password' },
];

const tab = ref('details');
const where = (key: string) =>
    key.startsWith('assignment')
        ? 'branches'
        : key.startsWith('roles')
          ? 'roles'
          : 'details';
const wrong = computed(
    () => new Set<string>(Object.keys(form.errors).map(where)),
);
const badge = (name: string) =>
    wrong.value.has(name)
        ? { badge: { text: 'Check', srLabel: 'This tab has something to fix' } }
        : {};
const tabs = computed(() => [
    { value: 'details', label: 'Details', ...badge('details') },
    {
        value: 'branches',
        label: 'Branch access',
        count: form.assignments.length,
        ...badge('branches'),
    },
    {
        value: 'roles',
        label: 'Roles',
        count: form.roles.length,
        ...badge('roles'),
    },
]);
const primary = (index: number) =>
    form.assignments.forEach((x, n) => (x.is_primary = n === index));
const toggle = (role: string) =>
    (form.roles = form.roles.includes(role)
        ? form.roles.filter((x) => x !== role)
        : [...form.roles, role]);

const done = { preserveScroll: true, onSuccess: () => emit('saved') };
const save = () => {
    form.transform(
        (data) =>
            Object.fromEntries(
                SENDS[props.mode].map((key) => [key, data[key]]),
            ) as typeof data,
    );

    if (props.mode === 'create') {
        form.post('/staff', {
            ...done,
            onError: (errors) => (tab.value = where(Object.keys(errors)[0])),
        });
    } else if (props.mode === 'edit') {
        form.patch(`/staff/${p?.id}`, done);
    } else if (props.mode === 'roles') {
        form.put(`/staff/${p?.id}/roles`, done);
    } else if (a) {
        form.patch(`/staff/${p?.id}/branch-assignments/${a.id}`, done);
    } else {
        form.post(`/staff/${p?.id}/branch-assignments`, done);
    }
};
const moreError = ref('');
const more = {
    ...done,
    onError: (errors: Record<string, string>) =>
        (moreError.value = errors.assignment ?? Object.values(errors)[0]),
};
const setPrimary = () =>
    router.post(
        `/staff/${p?.id}/branch-assignments/${a?.id}/primary`,
        {},
        more,
    );
const endAccess = () =>
    router.patch(
        `/staff/${p?.id}/branch-assignments/${a?.id}/end`,
        { valid_until: form.valid_until || props.today },
        more,
    );
const title = {
    create: 'New staff',
    edit: 'Edit profile',
    roles: 'Manage roles',
    branch: a ? 'Edit branch access' : 'Add branch access',
}[props.mode];
const hero = computed(() =>
    p
        ? {
              label: 'Staff',
              value: p.name,
              detail: p.roles.map(formatRoleLabel).join(', '),
          }
        : {
              label: 'Staff',
              value: form.name || 'New staff',
              detail: form.job_title || 'Staff account',
          },
);
const chip =
    'inline-flex min-h-10 cursor-pointer items-center rounded-full border px-4 text-[14px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
const field = 'grid min-w-0 content-start gap-2';
</script>

<template>
    <HrFormDialog
        :open="true"
        :title="title"
        :hero="hero"
        width="sm:max-w-[600px]"
        @update:open="(o) => !o && emit('close')"
    >
        <form id="staff-form" class="grid gap-4" @submit.prevent="save">
            <OperationalTabs
                v-if="mode === 'create'"
                v-model="tab"
                :tabs="tabs"
                label="New staff"
                variant="pill"
                class="max-w-full justify-self-start"
            />
            <div
                v-if="
                    mode === 'edit' || (mode === 'create' && tab === 'details')
                "
                class="grid gap-4 sm:grid-cols-2"
            >
                <div :class="field">
                    <label for="sf-name" class="text-sm font-medium"
                        >Full name</label
                    ><Input
                        id="sf-name"
                        v-model="form.name"
                        autocomplete="off"
                    /><InputError :message="err('name')" />
                </div>
                <div :class="field">
                    <label for="sf-email" class="text-sm font-medium"
                        >Work email</label
                    ><Input
                        id="sf-email"
                        v-model="form.email"
                        type="email"
                        autocomplete="off"
                    /><InputError :message="err('email')" />
                </div>
                <div :class="field">
                    <label for="sf-number" class="text-sm font-medium"
                        >Staff number</label
                    ><Input
                        id="sf-number"
                        v-model="form.staff_number"
                    /><InputError :message="err('staff_number')" />
                </div>
                <div :class="field">
                    <label for="sf-title" class="text-sm font-medium"
                        >Job title</label
                    ><Input id="sf-title" v-model="form.job_title" /><InputError
                        :message="err('job_title')"
                    />
                </div>
                <div :class="[field, 'sm:col-span-2']">
                    <span class="text-sm font-medium">Department</span
                    ><OperationalSelect
                        v-model="form.department_id"
                        label="Department"
                        :options="departments"
                    /><InputError :message="err('department_id')" />
                </div>
                <template v-if="mode === 'create'">
                    <div :class="[field, 'sm:col-span-2']">
                        <span class="text-sm font-medium">Sign-in</span>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="s in SIGN"
                                :key="s.value"
                                type="button"
                                :aria-pressed="
                                    form.credential_strategy === s.value
                                "
                                :class="[
                                    chip,
                                    form.credential_strategy === s.value
                                        ? 'border-primary bg-primary/10 text-primary'
                                        : 'border-border',
                                ]"
                                @click="form.credential_strategy = s.value"
                            >
                                {{ s.label }}
                            </button>
                        </div>
                    </div>
                    <template v-if="form.credential_strategy === 'password'">
                        <div :class="field">
                            <label for="sf-pass" class="text-sm font-medium"
                                >First password</label
                            ><PasswordInput
                                id="sf-pass"
                                v-model="form.password"
                                autocomplete="new-password"
                            /><InputError :message="err('password')" />
                        </div>
                        <div :class="field">
                            <label for="sf-pass2" class="text-sm font-medium"
                                >Confirm password</label
                            ><PasswordInput
                                id="sf-pass2"
                                v-model="form.password_confirmation"
                                autocomplete="new-password"
                            />
                        </div>
                    </template>
                    <label
                        class="flex min-h-10 items-center gap-2.5 text-[14px] font-medium sm:col-span-2"
                        ><input
                            v-model="form.is_active"
                            type="checkbox"
                            class="size-4"
                        />Active from today</label
                    >
                    <InputError :message="err('is_active')" />
                </template>
            </div>
            <div
                v-if="mode === 'create' && tab === 'branches'"
                class="grid gap-4"
            >
                <div
                    v-for="(x, i) in form.assignments"
                    :key="i"
                    class="grid gap-3 border-b pb-4 sm:grid-cols-2"
                >
                    <div
                        class="flex min-h-9 items-center justify-between gap-3 sm:col-span-2"
                    >
                        <label
                            class="flex items-center gap-2.5 text-[14px] font-medium"
                            ><input
                                type="radio"
                                name="sf-primary"
                                class="size-4"
                                :checked="x.is_primary"
                                @change="primary(i)"
                            />Primary branch</label
                        ><button
                            v-if="form.assignments.length > 1"
                            type="button"
                            class="min-h-9 text-[13px] font-medium text-destructive hover:underline"
                            @click="form.assignments.splice(i, 1)"
                        >
                            Remove
                        </button>
                    </div>
                    <div :class="field">
                        <span class="text-sm font-medium">Branch</span
                        ><OperationalSelect
                            v-model="x.branch_id"
                            label="Branch"
                            :options="branches"
                        /><InputError
                            :message="err(`assignments.${i}.branch_id`)"
                        />
                    </div>
                    <div :class="field">
                        <span class="text-sm font-medium">Type</span
                        ><OperationalSelect
                            v-model="x.assignment_type"
                            label="Type"
                            :options="TYPES"
                        />
                    </div>
                    <div :class="field">
                        <label :for="`sf-from-${i}`" class="text-sm font-medium"
                            >Start date</label
                        ><DateField
                            :id="`sf-from-${i}`"
                            v-model="x.valid_from"
                        /><InputError
                            :message="err(`assignments.${i}.valid_from`)"
                        />
                    </div>
                    <div :class="field">
                        <label :for="`sf-to-${i}`" class="text-sm font-medium"
                            >End date</label
                        ><DateField
                            :id="`sf-to-${i}`"
                            v-model="x.valid_until"
                        /><InputError
                            :message="err(`assignments.${i}.valid_until`)"
                        />
                    </div>
                </div>
                <InputError
                    :message="err('assignments') ?? err('assignment')"
                />
                <button
                    type="button"
                    class="min-h-10 justify-self-start text-[14px] font-medium text-link hover:underline"
                    @click="form.assignments.push(blank())"
                >
                    Add branch
                </button>
            </div>
            <div
                v-if="
                    mode === 'roles' || (mode === 'create' && tab === 'roles')
                "
            >
                <div
                    class="flex flex-wrap gap-2"
                    role="group"
                    aria-label="Roles"
                >
                    <button
                        v-for="r in options.roles"
                        :key="r"
                        type="button"
                        :aria-pressed="form.roles.includes(r)"
                        :class="[
                            chip,
                            form.roles.includes(r)
                                ? 'border-primary bg-primary/10 text-primary'
                                : 'border-border',
                        ]"
                        @click="toggle(r)"
                    >
                        {{ formatRoleLabel(r) }}
                    </button>
                </div>
                <InputError class="mt-2" :message="err('roles')" />
            </div>
            <div v-if="mode === 'branch'" class="grid gap-4 sm:grid-cols-2">
                <div :class="field">
                    <span class="text-sm font-medium">Branch</span
                    ><Input
                        v-if="a"
                        :model-value="a.branch.name"
                        disabled
                        aria-label="Branch"
                    /><OperationalSelect
                        v-else
                        v-model="form.branch_id"
                        label="Branch"
                        :options="branches"
                    /><InputError :message="err('branch_id')" />
                </div>
                <div :class="field">
                    <span class="text-sm font-medium">Type</span
                    ><OperationalSelect
                        v-model="form.assignment_type"
                        label="Type"
                        :options="TYPES"
                    /><InputError :message="err('assignment_type')" />
                </div>
                <div :class="field">
                    <label for="sf-from" class="text-sm font-medium"
                        >Start date</label
                    ><DateField
                        id="sf-from"
                        v-model="form.valid_from"
                    /><InputError :message="err('valid_from')" />
                </div>
                <div :class="field">
                    <label for="sf-to" class="text-sm font-medium"
                        >End date</label
                    ><DateField
                        id="sf-to"
                        v-model="form.valid_until"
                    /><InputError :message="err('valid_until')" />
                </div>
                <label
                    v-if="!a"
                    class="flex min-h-10 items-center gap-2.5 text-[14px] font-medium sm:col-span-2"
                    ><input
                        v-model="form.is_primary"
                        type="checkbox"
                        class="size-4"
                    />Primary branch</label
                >
                <InputError
                    class="sm:col-span-2"
                    :message="err('assignment') || moreError"
                />
            </div>
        </form>
        <template v-if="mode === 'branch' && a && a.state !== 'ended'" #more>
            <button v-if="a.canBecomePrimary" type="button" @click="setPrimary">
                Set as primary branch
            </button>
            <span
                v-else-if="
                    a.state === 'current' && !a.isPrimary && a.validUntil
                "
                class="text-[13px] text-muted-foreground"
                >A primary branch has no end date</span
            >
            <button type="button" class="text-destructive" @click="endAccess">
                End access {{ form.valid_until ? 'on end date' : 'today' }}
            </button>
        </template>
        <template #foot
            ><Button variant="outline" type="button" @click="emit('close')"
                >Cancel</Button
            ><Button
                type="submit"
                form="staff-form"
                :disabled="form.processing"
                >{{ mode === 'create' ? 'Create staff' : 'Save' }}</Button
            ></template
        >
    </HrFormDialog>
</template>
