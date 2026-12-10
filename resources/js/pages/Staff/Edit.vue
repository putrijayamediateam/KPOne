<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { formatRoleLabel } from '@/lib/displayLabels';
import type { StaffDetail, StaffOptions } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Staff', href: '/staff' }, { title: 'Edit' }],
    },
});
const props = defineProps<{ staff: StaffDetail; options: StaffOptions }>();
const form = useForm({
    name: props.staff.name,
    email: props.staff.email,
    staff_number: props.staff.staffNumber ?? '',
    job_title: props.staff.jobTitle ?? '',
    department_id: props.staff.departmentId ?? '',
});
const submit = () => form.patch(`/staff/${props.staff.id}`);

// Page review (owner, 9 Dec 2026), layout C: like New staff, a live preview of the staff page beside the form,
// with each changed field marked.
const initial = { ...form.data() };
type Field = keyof typeof initial;
const changed = (field: Field) => form[field] !== initial[field];
const changedCount = computed(
    () => (Object.keys(initial) as Field[]).filter(changed).length,
);
const initials = computed(
    () =>
        form.name
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((word) => word.charAt(0).toUpperCase())
            .join('') || '?',
);
// DD-43: a long address wraps after "@", not mid-word.
const emailParts = computed(() => {
    const at = form.email.lastIndexOf('@');

    return at < 0
        ? { local: form.email, domain: '' }
        : { local: form.email.slice(0, at), domain: form.email.slice(at + 1) };
});
const departmentName = computed(
    () =>
        props.options.departments.find(
            (department) => department.id === form.department_id,
        )?.name ?? null,
);
const fieldClass = (field: Field) => [
    'h-9 max-lg:h-11 rounded-full border bg-background px-3.5 text-sm transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
    changed(field) && 'border-primary',
];
</script>

<template>
    <Head :title="`Edit ${staff.name}`" />
    <PageFrame>
        <PageHeader title="Edit staff" :description="staff.name">
            <template #back>
                <BackLink :href="`/staff/${staff.id}`" label="Staff page" />
            </template>
            <template #actions>
                <Button variant="outline" as-child
                    ><Link :href="`/staff/${staff.id}`">Cancel</Link></Button
                >
                <Button
                    type="submit"
                    form="edit-staff-form"
                    :disabled="form.processing"
                    data-test="edit-staff-submit"
                    >Save profile</Button
                >
            </template>
        </PageHeader>

        <div
            class="grid items-start gap-4 lg:grid-cols-[minmax(280px,340px)_minmax(0,1fr)] 2xl:grid-cols-[minmax(320px,380px)_minmax(0,1fr)]"
            data-test="edit-staff-workspace"
        >
            <section
                class="min-w-0 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card max-lg:order-last sm:p-5 lg:sticky lg:top-4 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.28),rgba(10,132,255,0.08))] dark:ring-1 dark:ring-white/5"
                aria-labelledby="edit-staff-preview-heading"
                data-test="edit-staff-preview"
            >
                <p
                    id="edit-staff-preview-heading"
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
                            {{ form.name || 'No name' }}
                        </p>
                        <p
                            class="mt-0.5 text-[13px] [overflow-wrap:anywhere] text-muted-foreground"
                        >
                            {{ form.job_title || 'No job title' }}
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
                            <template v-if="form.email"
                                >{{ emailParts.local
                                }}<template v-if="emailParts.domain"
                                    >@<wbr />{{ emailParts.domain }}</template
                                ></template
                            ><template v-else>—</template>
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
                            Department
                        </dt>
                        <dd
                            class="mt-0.5 text-sm font-medium [overflow-wrap:break-word]"
                        >
                            {{ departmentName ?? '—' }}
                        </dd>
                    </div>
                </dl>

                <div class="mt-4">
                    <p class="text-[12.5px] text-muted-foreground">Roles</p>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        <span
                            v-for="role in staff.roles"
                            :key="role"
                            class="rounded-full bg-card/70 px-2.5 py-0.5 text-[12.5px] font-medium"
                            >{{ formatRoleLabel(role) }}</span
                        >
                        <span
                            v-if="staff.roles.length === 0"
                            class="text-sm text-muted-foreground"
                            >No role yet</span
                        >
                    </div>
                </div>
                <p class="mt-4 text-[12.5px] text-muted-foreground">
                    Roles, branches and status are changed on the staff page.
                </p>
            </section>

            <section
                class="min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                aria-labelledby="edit-staff-form-heading"
            >
                <div
                    class="flex flex-wrap items-baseline justify-between gap-2"
                >
                    <h2
                        id="edit-staff-form-heading"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Profile
                    </h2>
                    <span
                        class="text-[13px]"
                        :class="
                            changedCount
                                ? 'font-medium text-primary'
                                : 'text-muted-foreground'
                        "
                        data-test="edit-staff-changes"
                        aria-live="polite"
                        >{{
                            changedCount === 0
                                ? 'No changes yet'
                                : changedCount === 1
                                  ? '1 change to save'
                                  : `${changedCount} changes to save`
                        }}</span
                    >
                </div>
                <form
                    id="edit-staff-form"
                    class="mt-4 grid gap-5 sm:grid-cols-2"
                    @submit.prevent="submit"
                >
                    <div class="grid gap-2">
                        <div class="flex items-baseline gap-2">
                            <label
                                class="text-sm font-medium"
                                for="staff-edit-name"
                                >Full name</label
                            ><span
                                v-if="changed('name')"
                                class="text-[12.5px] text-primary"
                                >Changed</span
                            >
                        </div>
                        <input
                            id="staff-edit-name"
                            v-model="form.name"
                            :class="fieldClass('name')"
                        /><InputError :message="form.errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <div class="flex items-baseline gap-2">
                            <label
                                class="text-sm font-medium"
                                for="staff-edit-email"
                                >Work email</label
                            ><span
                                v-if="changed('email')"
                                class="text-[12.5px] text-primary"
                                >Changed</span
                            >
                        </div>
                        <input
                            id="staff-edit-email"
                            v-model="form.email"
                            type="email"
                            :class="fieldClass('email')"
                        /><InputError :message="form.errors.email" />
                    </div>
                    <div class="grid gap-2">
                        <div class="flex items-baseline gap-2">
                            <label
                                class="text-sm font-medium"
                                for="staff-edit-number"
                                >Staff number</label
                            ><span
                                v-if="changed('staff_number')"
                                class="text-[12.5px] text-primary"
                                >Changed</span
                            >
                        </div>
                        <input
                            id="staff-edit-number"
                            v-model="form.staff_number"
                            :class="fieldClass('staff_number')"
                        /><InputError :message="form.errors.staff_number" />
                    </div>
                    <div class="grid gap-2">
                        <div class="flex items-baseline gap-2">
                            <label
                                class="text-sm font-medium"
                                for="staff-edit-job-title"
                                >Job title</label
                            ><span
                                v-if="changed('job_title')"
                                class="text-[12.5px] text-primary"
                                >Changed</span
                            >
                        </div>
                        <input
                            id="staff-edit-job-title"
                            v-model="form.job_title"
                            :class="fieldClass('job_title')"
                        /><InputError :message="form.errors.job_title" />
                    </div>
                    <div class="grid gap-2 sm:col-span-2">
                        <div class="flex items-baseline gap-2">
                            <label
                                class="text-sm font-medium"
                                for="staff-edit-department"
                                >Department</label
                            ><span
                                v-if="changed('department_id')"
                                class="text-[12.5px] text-primary"
                                >Changed</span
                            >
                        </div>
                        <select
                            id="staff-edit-department"
                            v-model="form.department_id"
                            :class="fieldClass('department_id')"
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
                </form>
            </section>
        </div>
    </PageFrame>
</template>
