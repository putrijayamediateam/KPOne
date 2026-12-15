<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Check, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalTabs } from '@/components/ui/tabs';
import { formatRoleLabel } from '@/lib/displayLabels';
import type { StaffOptions } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Staff', href: '/staff' },
            { title: 'Create', href: '/staff/create' },
        ],
    },
});
const props = defineProps<{ options: StaffOptions; today: string }>();
type AssignmentInput = {
    branch_id: number | '';
    assignment_type: 'permanent' | 'temporary';
    is_primary: boolean;
    valid_from: string;
    valid_until: string;
};
const blankAssignment = (primary = false): AssignmentInput => ({
    branch_id: '',
    assignment_type: 'permanent',
    is_primary: primary,
    valid_from: props.today,
    valid_until: '',
});
const form = useForm<{
    name: string;
    email: string;
    staff_number: string;
    job_title: string;
    department_id: number | '';
    credential_strategy: 'google_only' | 'password';
    password: string;
    password_confirmation: string;
    is_active: boolean;
    roles: string[];
    assignments: AssignmentInput[];
}>({
    name: '',
    email: '',
    staff_number: '',
    job_title: '',
    department_id: '',
    credential_strategy: 'google_only',
    password: '',
    password_confirmation: '',
    is_active: true,
    roles: [],
    assignments: [blankAssignment(true)],
});
const toggleRole = (role: string, checked: boolean) => {
    form.roles = checked
        ? [...form.roles, role]
        : form.roles.filter((item) => item !== role);
    form.clearErrors('roles');
};
const makePrimary = (index: number) =>
    form.assignments.forEach(
        (assignment, assignmentIndex) =>
            (assignment.is_primary = index === assignmentIndex),
    );
const errorFor = (key: string) => (form.errors as Record<string, string>)[key];

// Page review (owner, 9 Dec 2026), layout C: a live preview of the new staff page beside three pill tabs.
const detailFields = [
    'name',
    'email',
    'staff_number',
    'job_title',
    'department_id',
    'credential_strategy',
    'password',
    'password_confirmation',
];
const tabWithError = (key: string) =>
    detailFields.includes(key)
        ? 'details'
        : key.startsWith('assignment')
          ? 'branches'
          : key.startsWith('roles')
            ? 'roles'
            : null;
const errorTabs = computed(
    () => new Set(Object.keys(form.errors).map(tabWithError)),
);
const errorBadge = { text: 'Check', srLabel: 'This tab has something to fix' };
const sectionTabs = computed(() => [
    {
        value: 'details',
        label: 'Details',
        ...(errorTabs.value.has('details') ? { badge: errorBadge } : {}),
    },
    {
        value: 'branches',
        label: 'Branch access',
        count: form.assignments.length,
        ...(errorTabs.value.has('branches') ? { badge: errorBadge } : {}),
    },
    {
        value: 'roles',
        label: 'Roles',
        count: form.roles.length,
        ...(errorTabs.value.has('roles') ? { badge: errorBadge } : {}),
    },
]);
const section = ref('details');
const submit = () =>
    form.post('/staff', {
        onError: (errors) => {
            const first = Object.keys(errors).map(tabWithError).find(Boolean);

            if (first) {
                section.value = first;
            }
        },
    });

const initials = computed(
    () =>
        form.name
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((word) => word.charAt(0).toUpperCase())
            .join('') || '?',
);
const primaryBranch = computed(() => {
    const primary = form.assignments.find(
        (assignment) => assignment.is_primary,
    );

    return (
        props.options.branches.find(
            (branch) => branch.id === primary?.branch_id,
        )?.name ?? null
    );
});
const departmentName = computed(
    () =>
        props.options.departments.find(
            (department) => department.id === form.department_id,
        )?.name ?? null,
);
const fieldClass =
    'h-9 max-lg:h-11 rounded-full border bg-background px-3.5 text-sm transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';
</script>

<template>
    <Head title="New staff" />
    <PageFrame>
        <PageHeader
            title="New staff"
            description="Add a person with their sign-in, branch and roles."
        >
            <template #back>
                <BackLink href="/staff" label="Staff" />
            </template>
            <template #actions>
                <Button variant="outline" as-child
                    ><Link href="/staff">Cancel</Link></Button
                >
                <Button
                    type="submit"
                    form="new-staff-form"
                    :disabled="form.processing"
                    data-test="new-staff-submit"
                    >Create staff</Button
                >
            </template>
        </PageHeader>

        <form
            id="new-staff-form"
            class="grid items-start gap-4 lg:grid-cols-[minmax(280px,340px)_minmax(0,1fr)] 2xl:grid-cols-[minmax(320px,380px)_minmax(0,1fr)]"
            data-test="new-staff-workspace"
            @submit.prevent="submit"
        >
            <section
                class="min-w-0 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card max-lg:order-last sm:p-5 lg:sticky lg:top-4 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.28),rgba(10,132,255,0.08))] dark:ring-1 dark:ring-white/5"
                aria-labelledby="new-staff-preview-heading"
                data-test="new-staff-preview"
            >
                <p
                    id="new-staff-preview-heading"
                    class="text-[12.5px] text-muted-foreground"
                >
                    Preview of their staff page
                </p>
                <div class="mt-3 flex items-center gap-3">
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-semibold text-primary-foreground"
                        aria-hidden="true"
                        >{{ initials }}</span
                    >
                    <div class="min-w-0">
                        <p
                            class="text-base leading-tight font-semibold [overflow-wrap:anywhere]"
                        >
                            {{ form.name || 'New staff member' }}
                        </p>
                        <p
                            class="mt-0.5 text-[13px] [overflow-wrap:anywhere] text-muted-foreground"
                        >
                            {{ form.job_title || 'No job title yet' }}
                        </p>
                    </div>
                </div>

                <dl class="mt-4 grid grid-cols-2 gap-2.5">
                    <div
                        class="col-span-2 min-w-0 rounded-2xl bg-card/70 px-4 py-3"
                    >
                        <dt class="text-[12.5px] text-muted-foreground">
                            Work email
                        </dt>
                        <dd
                            class="mt-0.5 text-sm font-medium [overflow-wrap:anywhere]"
                        >
                            {{ form.email || '—' }}
                        </dd>
                    </div>
                    <div class="min-w-0 rounded-2xl bg-card/70 px-4 py-3">
                        <dt class="text-[12.5px] text-muted-foreground">
                            Staff number
                        </dt>
                        <dd
                            class="mt-0.5 text-sm font-medium [overflow-wrap:anywhere]"
                        >
                            {{ form.staff_number || '—' }}
                        </dd>
                    </div>
                    <div class="min-w-0 rounded-2xl bg-card/70 px-4 py-3">
                        <dt class="text-[12.5px] text-muted-foreground">
                            Sign-in
                        </dt>
                        <dd class="mt-0.5 text-sm font-medium">
                            {{
                                form.credential_strategy === 'password'
                                    ? 'Password'
                                    : 'Google'
                            }}
                        </dd>
                    </div>
                    <div class="min-w-0 rounded-2xl bg-card/70 px-4 py-3">
                        <dt class="text-[12.5px] text-muted-foreground">
                            Department
                        </dt>
                        <dd
                            class="mt-0.5 text-sm font-medium [overflow-wrap:break-word]"
                        >
                            {{ departmentName ?? '—' }}
                        </dd>
                    </div>
                    <div class="min-w-0 rounded-2xl bg-card/70 px-4 py-3">
                        <dt class="text-[12.5px] text-muted-foreground">
                            Primary branch
                        </dt>
                        <dd
                            class="mt-0.5 text-sm font-medium [overflow-wrap:break-word]"
                            :class="!primaryBranch && 'text-muted-foreground'"
                        >
                            {{ primaryBranch ?? 'Not chosen' }}
                        </dd>
                    </div>
                </dl>

                <div class="mt-4">
                    <p class="text-[12.5px] text-muted-foreground">Roles</p>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        <span
                            v-for="role in form.roles"
                            :key="role"
                            class="rounded-full bg-card/70 px-2.5 py-0.5 text-[12.5px] font-medium"
                            >{{ formatRoleLabel(role) }}</span
                        >
                        <span
                            v-if="form.roles.length === 0"
                            class="text-sm text-muted-foreground"
                            >None chosen yet</span
                        >
                    </div>
                </div>

                <label
                    class="mt-4 flex cursor-pointer items-start gap-3 rounded-2xl bg-card/70 px-4 py-3 text-sm"
                    ><input
                        v-model="form.is_active"
                        type="checkbox"
                        class="mt-0.5 size-4 accent-primary"
                    /><span
                        ><span class="font-medium">Active from today</span
                        ><span
                            class="mt-0.5 block text-[12.5px] text-muted-foreground"
                            >Active staff need a primary branch that starts
                            today. Inactive accounts can't sign in.</span
                        ></span
                    ></label
                >
                <InputError class="mt-2" :message="errorFor('is_active')" />
            </section>

            <section
                class="min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                data-test="new-staff-sections"
            >
                <OperationalTabs
                    v-model="section"
                    :tabs="sectionTabs"
                    label="New staff sections"
                    variant="pill"
                />

                <div
                    v-show="section === 'details'"
                    class="mt-4 grid gap-4 sm:grid-cols-2"
                    data-test="new-staff-details"
                >
                    <div class="grid gap-2">
                        <label for="staff-name" class="text-sm font-medium"
                            >Full name</label
                        ><input
                            id="staff-name"
                            v-model="form.name"
                            :class="fieldClass"
                            autocomplete="off"
                        /><InputError :message="form.errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <label for="staff-email" class="text-sm font-medium"
                            >Work email</label
                        ><input
                            id="staff-email"
                            v-model="form.email"
                            type="email"
                            :class="fieldClass"
                            autocomplete="off"
                        /><InputError :message="form.errors.email" />
                    </div>
                    <div class="grid gap-2">
                        <label for="staff-number" class="text-sm font-medium"
                            >Staff number</label
                        ><input
                            id="staff-number"
                            v-model="form.staff_number"
                            :class="fieldClass"
                        /><InputError :message="form.errors.staff_number" />
                    </div>
                    <div class="grid gap-2">
                        <label for="staff-job-title" class="text-sm font-medium"
                            >Job title</label
                        ><input
                            id="staff-job-title"
                            v-model="form.job_title"
                            :class="fieldClass"
                        /><InputError :message="form.errors.job_title" />
                    </div>
                    <div class="grid gap-2 sm:col-span-2">
                        <label
                            for="staff-department"
                            class="text-sm font-medium"
                            >Department</label
                        ><select
                            id="staff-department"
                            v-model="form.department_id"
                            :class="fieldClass"
                        >
                            <option value="" disabled>Select department</option>
                            <option
                                v-for="department in options.departments"
                                :key="department.id"
                                :value="department.id"
                            >
                                {{ department.name }}
                            </option></select
                        ><InputError :message="form.errors.department_id" />
                    </div>
                    <div class="grid gap-2 sm:col-span-2">
                        <span
                            id="staff-sign-in-method"
                            class="text-sm font-medium"
                            >Sign-in</span
                        >
                        <div
                            role="radiogroup"
                            aria-labelledby="staff-sign-in-method"
                            class="grid gap-2 sm:grid-cols-2"
                        >
                            <label
                                class="cursor-pointer rounded-2xl border p-3.5 text-sm"
                                :class="
                                    form.credential_strategy === 'google_only'
                                        ? 'border-primary bg-primary/10'
                                        : 'border-transparent bg-muted/50'
                                "
                                ><input
                                    v-model="form.credential_strategy"
                                    type="radio"
                                    value="google_only"
                                    class="mr-2 accent-primary"
                                /><span class="font-medium"
                                    >Sign in with Google</span
                                ><span
                                    class="mt-1 block text-[12.5px] text-muted-foreground"
                                    >Their first Google sign-in must use this
                                    work email. KPJaya keeps no Google
                                    token.</span
                                ></label
                            ><label
                                class="cursor-pointer rounded-2xl border p-3.5 text-sm"
                                :class="
                                    form.credential_strategy === 'password'
                                        ? 'border-primary bg-primary/10'
                                        : 'border-transparent bg-muted/50'
                                "
                                ><input
                                    v-model="form.credential_strategy"
                                    type="radio"
                                    value="password"
                                    class="mr-2 accent-primary"
                                /><span class="font-medium"
                                    >Set a first password</span
                                ><span
                                    class="mt-1 block text-[12.5px] text-muted-foreground"
                                    >Typed once here. KPJaya saves only a
                                    scrambled copy and never shows it
                                    again.</span
                                ></label
                            >
                        </div>
                        <InputError
                            :message="form.errors.credential_strategy"
                        />
                    </div>
                    <template v-if="form.credential_strategy === 'password'"
                        ><div class="grid gap-2">
                            <label
                                for="staff-password"
                                class="text-sm font-medium"
                                >First password</label
                            ><input
                                id="staff-password"
                                v-model="form.password"
                                type="password"
                                autocomplete="new-password"
                                :class="fieldClass"
                            /><InputError :message="form.errors.password" />
                        </div>
                        <div class="grid gap-2">
                            <label
                                for="staff-password-confirmation"
                                class="text-sm font-medium"
                                >Confirm password</label
                            ><input
                                id="staff-password-confirmation"
                                v-model="form.password_confirmation"
                                type="password"
                                autocomplete="new-password"
                                :class="fieldClass"
                            /></div
                    ></template>
                </div>

                <div
                    v-show="section === 'branches'"
                    class="mt-4"
                    data-test="new-staff-branches"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <p class="max-w-xl text-[13px] text-muted-foreground">
                            One primary branch that starts today. Other branches
                            may start later.
                        </p>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="rounded-full"
                            @click="form.assignments.push(blankAssignment())"
                            ><Plus class="size-4" /> Add branch</Button
                        >
                    </div>
                    <div class="mt-3 flex flex-col gap-3">
                        <div
                            v-for="(assignment, index) in form.assignments"
                            :key="index"
                            class="rounded-2xl p-4"
                            :class="
                                assignment.is_primary
                                    ? 'bg-[rgba(0,122,255,0.10)] dark:bg-[rgba(10,132,255,0.18)]'
                                    : 'bg-muted/50'
                            "
                        >
                            <div
                                class="mb-3 flex items-center justify-between gap-3"
                            >
                                <div class="text-sm font-semibold">
                                    Branch {{ index + 1
                                    }}<span
                                        v-if="assignment.is_primary"
                                        class="ml-2 rounded-full bg-primary px-2 py-0.5 text-[11px] font-semibold text-primary-foreground"
                                        >Primary</span
                                    >
                                </div>
                                <Button
                                    v-if="form.assignments.length > 1"
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    class="rounded-full"
                                    @click="form.assignments.splice(index, 1)"
                                    ><Trash2 class="size-4" /> Remove</Button
                                >
                            </div>
                            <div
                                class="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-4"
                            >
                                <div class="grid gap-2 xl:col-span-2">
                                    <label
                                        :for="`staff-assignment-${index}-branch`"
                                        class="text-[12.5px] font-medium"
                                        >Branch</label
                                    ><select
                                        :id="`staff-assignment-${index}-branch`"
                                        v-model="assignment.branch_id"
                                        :class="fieldClass"
                                    >
                                        <option value="" disabled>
                                            Select branch
                                        </option>
                                        <option
                                            v-for="branch in options.branches"
                                            :key="branch.id"
                                            :value="branch.id"
                                        >
                                            {{ branch.name }}
                                        </option></select
                                    ><InputError
                                        :message="
                                            errorFor(
                                                `assignments.${index}.branch_id`,
                                            )
                                        "
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <label
                                        :for="`staff-assignment-${index}-type`"
                                        class="text-[12.5px] font-medium"
                                        >Type</label
                                    ><select
                                        :id="`staff-assignment-${index}-type`"
                                        v-model="assignment.assignment_type"
                                        :class="fieldClass"
                                    >
                                        <option value="permanent">
                                            Permanent
                                        </option>
                                        <option value="temporary">
                                            Temporary
                                        </option>
                                    </select>
                                </div>
                                <label
                                    class="flex cursor-pointer items-center gap-2 text-sm md:mt-7"
                                    ><input
                                        type="radio"
                                        name="primary-assignment"
                                        class="size-4 accent-primary"
                                        :checked="assignment.is_primary"
                                        @change="makePrimary(index)"
                                    />
                                    Primary branch</label
                                >
                                <div class="grid gap-2">
                                    <label
                                        :for="`staff-assignment-${index}-from`"
                                        class="text-[12.5px] font-medium"
                                        >Valid from</label
                                    ><DateField
                                        :id="`staff-assignment-${index}-from`"
                                        v-model="assignment.valid_from"
                                    /><InputError
                                        :message="
                                            errorFor(
                                                `assignments.${index}.valid_from`,
                                            )
                                        "
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <label
                                        :for="`staff-assignment-${index}-until`"
                                        class="text-[12.5px] font-medium"
                                        >Valid until (last day)</label
                                    ><DateField
                                        :id="`staff-assignment-${index}-until`"
                                        v-model="assignment.valid_until"
                                    /><InputError
                                        :message="
                                            errorFor(
                                                `assignments.${index}.valid_until`,
                                            )
                                        "
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                    <InputError
                        :message="form.errors.assignments"
                        class="mt-2"
                    />
                    <!-- The server refuses some assignments under the key `assignment` (for example an expiring primary). -->
                    <InputError :message="errorFor('assignment')" />
                </div>

                <div
                    v-show="section === 'roles'"
                    class="mt-4"
                    data-test="new-staff-roles"
                >
                    <p class="text-[13px] text-muted-foreground">
                        Only roles you may give are listed. Pick one or more.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <label
                            v-for="role in options.roles"
                            :key="role"
                            class="flex cursor-pointer items-center gap-1.5 rounded-full px-3.5 py-2 text-sm font-medium transition-colors has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50"
                            :class="
                                form.roles.includes(role)
                                    ? 'bg-[rgba(0,122,255,0.14)] text-primary dark:bg-[rgba(10,132,255,0.24)]'
                                    : 'bg-muted/60 hover:bg-muted'
                            "
                            ><input
                                type="checkbox"
                                class="sr-only"
                                :checked="form.roles.includes(role)"
                                @change="
                                    toggleRole(
                                        role,
                                        ($event.target as HTMLInputElement)
                                            .checked,
                                    )
                                "
                            /><Check
                                v-if="form.roles.includes(role)"
                                class="size-4"
                                aria-hidden="true"
                            />{{ formatRoleLabel(role) }}</label
                        >
                    </div>
                    <InputError class="mt-2" :message="form.errors.roles" />
                </div>
            </section>
        </form>
    </PageFrame>
</template>
