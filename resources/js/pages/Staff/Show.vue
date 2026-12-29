<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Building2, Pencil } from '@lucide/vue';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
import { formatAuditEventLabel, formatRoleLabel } from '@/lib/displayLabels';
import { formatDate, formatDateTime } from '@/lib/presentation';
import type { StaffDetail, StaffOptions } from '@/types';
import AssignmentStateBadge from './Partials/AssignmentStateBadge.vue';
import BranchAssignmentDialog from './Partials/BranchAssignmentDialog.vue';
import RoleManagementDialog from './Partials/RoleManagementDialog.vue';
import StatusConfirmationDialog from './Partials/StatusConfirmationDialog.vue';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Staff', href: '/staff' }, { title: 'Detail' }],
    },
});
const props = defineProps<{
    staff: StaffDetail;
    options: StaffOptions | null;
    today: string;
}>();
const primaryError = ref<string>();
const primaryAssignmentId = ref<number>();
const label = (value: string) =>
    value
        .replaceAll('_', ' ')
        .replaceAll('.', ' · ')
        .replace(/\b\w/g, (character) => character.toUpperCase());
const emailParts = computed(() => {
    const at = props.staff.email.lastIndexOf('@');

    return at < 0
        ? { local: props.staff.email, domain: '' }
        : {
              local: props.staff.email.slice(0, at),
              domain: props.staff.email.slice(at + 1),
          };
});
// DD-43: the shared KPJaya formats ("1 Jan 2026", "1 Jan 2026, 9:16 AM").
const date = (value: string | null) =>
    value
        ? value.includes('T')
            ? formatDateTime(value)
            : formatDate(value)
        : '—';
const signInLabel = (configuration: StaffDetail['signInConfiguration']) =>
    ({
        password: 'Password',
        google_awaiting_first_sign_in: 'Google · Awaiting first sign-in',
        google_linked: 'Google · Linked',
    })[configuration];
const initials = computed(() =>
    props.staff.name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase())
        .join(''),
);
// Page review (owner, 9 Dec 2026), layout B: branch access and history are pill tabs beside the profile card.
const sectionTabs = computed(() => [
    {
        value: 'branches',
        label: 'Branch access',
        count: props.staff.assignments.length,
    },
    // recentAudit is empty for a viewer without audit access, so the tab hides with it.
    ...(props.staff.recentAudit.length
        ? [
              {
                  value: 'history',
                  label: 'History',
                  count: props.staff.recentAudit.length,
              },
          ]
        : []),
]);
const section = ref('branches');
const setPrimary = (assignmentId: number) => {
    primaryError.value = undefined;
    primaryAssignmentId.value = assignmentId;

    router.post(
        `/staff/${props.staff.id}/branch-assignments/${assignmentId}/primary`,
        {},
        {
            preserveScroll: true,
            onError: (errors) => {
                primaryError.value =
                    errors.assignment ??
                    Object.values(errors)[0] ??
                    'The primary branch could not be changed.';
            },
            onFinish: () => (primaryAssignmentId.value = undefined),
        },
    );
};
</script>

<template>
    <Head :title="staff.name" />
    <PageFrame>
        <PageHeader :title="staff.name">
            <template #back>
                <BackLink href="/staff" label="Directory" />
            </template>
            <template #title-extra>
                <StatusBadge
                    :status="staff.isActive ? 'active' : 'inactive'"
                    :tone="staff.isActive ? 'success' : 'neutral'"
                    :label="staff.isActive ? 'Active' : 'Inactive'"
                />
            </template>
            <template #description>
                <span class="[overflow-wrap:anywhere]"
                    >{{ staff.staffNumber ?? 'No staff number'
                    }}<template v-if="staff.department">
                        · {{ staff.department }}</template
                    ></span
                >
            </template>
            <template #actions>
                <Button v-if="staff.can.update" variant="outline" as-child
                    ><Link :href="`/staff/${staff.id}/edit`"
                        ><Pencil class="size-4" /> Edit profile</Link
                    ></Button
                >
                <RoleManagementDialog
                    v-if="staff.can.manageRoles && options"
                    :staff-id="staff.id"
                    :staff-name="staff.name"
                    :current-roles="staff.roles"
                    :roles="options.roles"
                />
                <StatusConfirmationDialog
                    v-if="staff.can.manageStatus"
                    :staff-id="staff.id"
                    :staff-name="staff.name"
                    :is-active="staff.isActive"
                />
            </template>
        </PageHeader>

        <!-- Page review (owner, 9 Dec 2026), layout B: the profile card on the left, branch access and history on the right. -->
        <div
            class="grid items-start gap-4 lg:grid-cols-[minmax(280px,340px)_minmax(0,1fr)] 2xl:grid-cols-[minmax(320px,380px)_minmax(0,1fr)]"
            data-test="staff-member-workspace"
        >
            <section
                class="min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                aria-labelledby="staff-profile-heading"
                data-test="staff-profile-card"
            >
                <div class="flex items-center gap-3">
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-semibold text-primary-foreground"
                        aria-hidden="true"
                        >{{ initials }}</span
                    >
                    <div class="min-w-0">
                        <h2
                            id="staff-profile-heading"
                            class="text-base leading-tight font-semibold [overflow-wrap:anywhere]"
                        >
                            {{ staff.name }}
                        </h2>
                        <p
                            class="mt-0.5 text-[13px] [overflow-wrap:anywhere] text-muted-foreground"
                        >
                            {{ staff.jobTitle ?? 'No job title' }}
                        </p>
                    </div>
                </div>

                <dl class="mt-4 grid grid-cols-2 gap-2.5">
                    <div
                        class="col-span-2 min-w-0 rounded-2xl bg-muted/50 px-4 py-3"
                    >
                        <dt class="text-[12.5px] text-muted-foreground">
                            Work email
                        </dt>
                        <!-- DD-43: wrap a long address after "@" rather than mid-word. -->
                        <dd
                            class="mt-0.5 text-sm font-medium [overflow-wrap:anywhere]"
                        >
                            {{ emailParts.local
                            }}<template v-if="emailParts.domain"
                                >@<wbr />{{ emailParts.domain }}</template
                            >
                        </dd>
                    </div>
                    <div class="min-w-0 rounded-2xl bg-muted/50 px-4 py-3">
                        <dt class="text-[12.5px] text-muted-foreground">
                            Staff number
                        </dt>
                        <dd class="mt-0.5 text-sm font-medium">
                            {{ staff.staffNumber ?? 'Not assigned' }}
                        </dd>
                    </div>
                    <div class="min-w-0 rounded-2xl bg-muted/50 px-4 py-3">
                        <dt class="text-[12.5px] text-muted-foreground">
                            Sign-in
                        </dt>
                        <dd class="mt-0.5 text-sm font-medium">
                            {{ signInLabel(staff.signInConfiguration) }}
                        </dd>
                    </div>
                    <div class="min-w-0 rounded-2xl bg-muted/50 px-4 py-3">
                        <dt class="text-[12.5px] text-muted-foreground">
                            Department
                        </dt>
                        <dd
                            class="mt-0.5 text-sm font-medium [overflow-wrap:break-word]"
                        >
                            {{ staff.department ?? 'Not assigned' }}
                        </dd>
                    </div>
                    <div class="min-w-0 rounded-2xl bg-muted/50 px-4 py-3">
                        <dt class="text-[12.5px] text-muted-foreground">
                            Created
                        </dt>
                        <!-- The date alone fits the half-width tile; the time stays in the tooltip. -->
                        <dd
                            class="mt-0.5 text-sm font-medium whitespace-nowrap"
                            :title="date(staff.createdAt)"
                        >
                            {{
                                staff.createdAt
                                    ? formatDate(staff.createdAt)
                                    : '—'
                            }}
                        </dd>
                    </div>
                </dl>

                <div class="mt-4 space-y-3 border-t pt-4">
                    <div>
                        <div class="text-[12.5px] text-muted-foreground">
                            Primary branch
                        </div>
                        <div class="mt-0.5 font-semibold">
                            {{
                                staff.primaryBranch?.name ??
                                'No effective primary branch'
                            }}
                        </div>
                    </div>
                    <div>
                        <div class="text-[12.5px] text-muted-foreground">
                            Roles
                        </div>
                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                            <span
                                v-for="role in staff.roles"
                                :key="role"
                                class="rounded-full bg-muted px-2.5 py-0.5 text-[12.5px] font-medium"
                                >{{ formatRoleLabel(role) }}</span
                            >
                            <span
                                v-if="staff.roles.length === 0"
                                class="text-sm text-muted-foreground"
                                >No role yet</span
                            >
                        </div>
                    </div>
                </div>
            </section>

            <section
                class="min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                data-test="staff-member-sections"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <OperationalTabs
                        v-model="section"
                        :tabs="sectionTabs"
                        label="Staff member details"
                        variant="pill"
                    />
                    <BranchAssignmentDialog
                        v-if="
                            section === 'branches' &&
                            staff.can.manageAccess &&
                            options
                        "
                        :staff-id="staff.id"
                        :staff-name="staff.name"
                        :branches="options.branches"
                        :today="today"
                    />
                </div>

                <div
                    v-show="section === 'branches'"
                    class="mt-4"
                    data-test="staff-branch-access"
                >
                    <p class="text-[13px] text-muted-foreground">
                        Past, current and future access. The primary branch is
                        the one KPJaya opens first.
                    </p>
                    <InputError class="mt-2" :message="primaryError" />
                    <ul class="mt-3 flex flex-col gap-2">
                        <li
                            v-for="assignment in staff.assignments"
                            :key="assignment.id"
                            class="flex flex-col justify-between gap-3 rounded-2xl p-3 sm:p-4 md:flex-row md:items-center"
                            :class="
                                assignment.isPrimary
                                    ? 'bg-[rgba(0,122,255,0.10)] dark:bg-[rgba(10,132,255,0.18)]'
                                    : 'bg-muted/50'
                            "
                        >
                            <div class="flex min-w-0 items-center gap-3">
                                <span
                                    class="flex size-9 shrink-0 items-center justify-center rounded-full"
                                    :class="
                                        assignment.isPrimary
                                            ? 'bg-primary text-primary-foreground'
                                            : 'bg-card text-muted-foreground'
                                    "
                                    aria-hidden="true"
                                    ><Building2 class="size-4"
                                /></span>
                                <div class="min-w-0">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <span class="font-semibold">{{
                                            assignment.branch.name
                                        }}</span
                                        ><StatusBadge
                                            v-if="assignment.isPrimary"
                                            status="primary"
                                            tone="success"
                                            label="Primary"
                                        /><AssignmentStateBadge
                                            :state="assignment.state"
                                        />
                                    </div>
                                    <div
                                        class="mt-0.5 text-[12.5px] text-muted-foreground"
                                    >
                                        {{ label(assignment.assignmentType) }}
                                        ·
                                        <template v-if="assignment.validUntil"
                                            >{{ date(assignment.validFrom) }} to
                                            {{ date(assignment.validUntil) }}
                                            (inclusive)</template
                                        ><template v-else>{{
                                            `From ${date(assignment.validFrom)}, no end date`
                                        }}</template>
                                    </div>
                                </div>
                            </div>
                            <div
                                v-if="staff.can.manageAccess && options"
                                class="flex shrink-0 flex-wrap items-center gap-2 max-md:pl-12 md:justify-end"
                            >
                                <Button
                                    v-if="assignment.canBecomePrimary"
                                    size="sm"
                                    variant="outline"
                                    class="rounded-full"
                                    :disabled="
                                        primaryAssignmentId === assignment.id
                                    "
                                    @click="setPrimary(assignment.id)"
                                    >Set primary</Button
                                ><span
                                    v-else-if="
                                        assignment.state === 'current' &&
                                        !assignment.isPrimary &&
                                        staff.isActive &&
                                        assignment.validUntil
                                    "
                                    class="max-w-44 text-[12.5px] text-muted-foreground md:text-right"
                                    >Primary needs an assignment with no end
                                    date.</span
                                ><BranchAssignmentDialog
                                    :staff-id="staff.id"
                                    :staff-name="staff.name"
                                    :branches="options.branches"
                                    :today="today"
                                    :assignment="assignment"
                                />
                            </div>
                        </li>
                    </ul>
                    <p
                        v-if="staff.assignments.length === 0"
                        class="mt-3 rounded-2xl bg-muted/50 p-6 text-center text-sm text-muted-foreground"
                    >
                        No branch assignments are visible in your current scope.
                    </p>
                </div>

                <div
                    v-if="staff.recentAudit.length"
                    v-show="section === 'history'"
                    class="mt-4"
                    data-test="staff-history"
                >
                    <p class="text-[13px] text-muted-foreground">
                        Recent changes to this person's roles, branches and
                        status.
                    </p>
                    <ol class="mt-3 flex flex-col">
                        <li
                            v-for="(entry, index) in staff.recentAudit"
                            :key="entry.id"
                            class="relative flex gap-3 pb-4 last:pb-0"
                        >
                            <span
                                class="relative z-10 mt-1.5 size-2.5 shrink-0 rounded-full bg-primary"
                                aria-hidden="true"
                            />
                            <span
                                v-if="index < staff.recentAudit.length - 1"
                                class="absolute top-4 bottom-0 left-[4.5px] w-px bg-border"
                                aria-hidden="true"
                            />
                            <div class="min-w-0">
                                <div class="text-sm font-medium">
                                    {{
                                        formatAuditEventLabel(
                                            entry.event,
                                            entry.roleNames,
                                        )
                                    }}
                                </div>
                                <div
                                    class="text-[12.5px] text-muted-foreground"
                                >
                                    {{ entry.actor ?? 'System' }} ·
                                    <span class="whitespace-nowrap">{{
                                        date(entry.occurredAt)
                                    }}</span>
                                </div>
                            </div>
                        </li>
                    </ol>
                    <Button
                        variant="outline"
                        size="sm"
                        class="mt-4 rounded-full"
                        as-child
                        ><Link href="/audit-logs">Open audit logs</Link></Button
                    >
                </div>
            </section>
        </div>
    </PageFrame>
</template>
