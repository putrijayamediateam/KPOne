<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Check, ChevronRight, Plus, Search, X } from '@lucide/vue';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import { StatusBadge } from '@/components/ui/status';
import { formatAuditEventLabel, formatRoleLabel } from '@/lib/displayLabels';
import { formatDate, formatDateTime } from '@/lib/presentation';
import type {
    PaginatedStaff,
    StaffDetail,
    StaffOptions,
    StaffSummary,
} from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Staff', href: '/staff' }] },
});

const props = defineProps<{
    staff: PaginatedStaff;
    filters: {
        search?: string;
        branch?: string;
        department?: string;
        role?: string;
        status?: string;
    };
    filterOptions: StaffOptions;
    canCreate: boolean;
    // Stage 3: sign-in method, creation date and recent access changes for the selected person; null when none.
    selectedDetail?: SelectedDetail | null;
    // HR-17e: HR's staff-account requests; null for anyone who may not create staff accounts.
    accountRequests?: AccountRequest[] | null;
    // HR-15a: locum sign-ins HR asked for, and the locum accounts that can be linked; same audience.
    locumSignIns?: { requests: LocumSignIn[] } | null;
}>();

type SelectedDetail = {
    id: number;
    signInConfiguration: StaffDetail['signInConfiguration'];
    createdAt: string | null;
    // null: this viewer may not read the audit log, so the card is not shown.
    recentAudit: StaffDetail['recentAudit'] | null;
};
type LocumSignIn = {
    id: string;
    name: string;
    email: string;
    requestedOn: string;
    requestedBy: string;
    lockVersion: number;
    // HR-22b: Locum, or Locum doctor (the account also holds Resident Doctor).
    role: 'locum' | 'locum_doctor';
    roleLabel: string;
    // Whether this viewer may give the roles asked for (today only the Director).
    canCreate: boolean;
    // The account with the email HR asked for, holding exactly the roles asked for; null until it is created.
    account: { id: string; name: string } | null;
};
const page = usePage();
const linkError = computed(() => {
    const errors = (page.props.errors ?? {}) as Record<
        string,
        string | undefined
    >;

    return errors.user_id ?? errors.request ?? errors.records ?? null;
});
const linking = ref<string | null>(null);
// HR-22b: what to create when no matching account exists yet.
const noAccountText = (request: LocumSignIn) =>
    !request.canCreate
        ? 'No account with this email yet. Ask the Director to create it.'
        : request.role === 'locum_doctor'
          ? 'No account with this email yet. Create it with Create staff, using this email and both the Locum and Resident Doctor roles.'
          : 'No account with this email yet. Create it with Create staff, using this email and the Locum role only.';
const linkLocum = (request: LocumSignIn) => {
    linking.value = request.id;
    router.post(
        `/staff/locum-sign-ins/${request.id}/link`,
        {
            user_id: request.account?.id ?? '',
            expected_lock_version: request.lockVersion,
            idempotency_key: crypto.randomUUID(),
        },
        { preserveScroll: true, onFinish: () => (linking.value = null) },
    );
};

type AccountRequest = {
    id: string;
    name: string;
    email: string;
    position: string;
    branch: string;
    requestedOn: string;
    requestedBy: string;
    lockVersion: number;
};
const marking = ref<AccountRequest | null>(null);
const markKey = ref(crypto.randomUUID());
const markProcessing = ref(false);
const markDone = () => {
    const request = marking.value;

    if (!request) {
        return;
    }

    markProcessing.value = true;
    router.post(
        `/staff/account-requests/${request.id}/done`,
        {
            expected_lock_version: request.lockVersion,
            idempotency_key: markKey.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                marking.value = null;
                markKey.value = crypto.randomUUID();
            },
            onFinish: () => (markProcessing.value = false),
        },
    );
};

const form = reactive({
    search: props.filters.search ?? '',
    branch: props.filters.branch ?? '',
    department: props.filters.department ?? '',
    role: props.filters.role ?? '',
    status: props.filters.status ?? '',
});
const branchOptions = computed(() => [
    { value: '', label: 'All branches' },
    ...props.filterOptions.branches.map((branch) => ({
        value: String(branch.id),
        label: branch.name,
    })),
]);
const departmentOptions = computed(() => [
    { value: '', label: 'All departments' },
    ...props.filterOptions.departments.map((department) => ({
        value: String(department.id),
        label: department.name,
    })),
]);
const roleOptions = computed(() => [
    { value: '', label: 'All roles' },
    ...props.filterOptions.roles.map((role) => ({
        value: role,
        label: formatRoleLabel(role),
    })),
]);
const statusOptions = [
    { value: '', label: 'Any status' },
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
];

const applyFilters = () =>
    router.get('/staff', form, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
const clearFilters = () => {
    Object.assign(form, {
        search: '',
        branch: '',
        department: '',
        role: '',
        status: '',
    });
    applyFilters();
};

// Stage 3: master-detail like the demo. The selected person is built from the rows already on this page.
const selectedId = ref<number | null>(props.staff.data[0]?.id ?? null);
const selected = computed<StaffSummary | null>(
    () =>
        props.staff.data.find((member) => member.id === selectedId.value) ??
        props.staff.data[0] ??
        null,
);
watch(
    () => props.staff.data,
    (rows) => {
        if (!rows.some((member) => member.id === selectedId.value)) {
            selectedId.value = rows[0]?.id ?? null;
        }
    },
);
// The extra panel data belongs to one person; show it only while it matches the selected row.
const detail = computed<SelectedDetail | null>(() =>
    props.selectedDetail && props.selectedDetail.id === selected.value?.id
        ? props.selectedDetail
        : null,
);
// Below xl the detail panel sits under the list: bring it into view when a person is chosen.
const pick = (id: number) => {
    selectedId.value = id;

    if (typeof window !== 'undefined' && window.innerWidth < 1280) {
        nextTick(() =>
            document
                .querySelector('[data-test="staff-detail"]')
                ?.scrollIntoView({ behavior: 'smooth', block: 'start' }),
        );
    }
};
watch(selectedId, (id) => {
    if (id !== null && props.selectedDetail?.id !== id) {
        router.reload({
            only: ['selectedDetail'],
            data: { selected: id },
            replace: true,
        });
    }
});
// The demo's Rules card: the staff-authority rules the server already enforces (AGENTS.md).
const rules = [
    'Nobody can change their own roles, branches or status.',
    'You can only give a role whose rights you hold yourself.',
    'Every active staff member keeps exactly one primary branch.',
    'Only a Director can change a Director.',
];
// All roles the filter lists, plus any role this person holds that the list omits.
const allRoles = (member: StaffSummary) => [
    ...new Set([...props.filterOptions.roles, ...member.roles]),
];
const profileHref = (member: StaffSummary) => `/staff/${member.id}`;
const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join('');
const summaryLine = (member: StaffSummary) =>
    [
        member.roles.map(formatRoleLabel).join(', ') || null,
        member.primaryBranch?.name ?? null,
    ]
        .filter(Boolean)
        .join(' · ');
const roleChips = computed(() => [
    { value: '', label: 'All' },
    ...props.filterOptions.roles.map((role) => ({
        value: role,
        label: formatRoleLabel(role),
    })),
]);
const pickRole = (role: string) => {
    form.role = role;
    applyFilters();
};

// The paginator sends labels as HTML entities (sometimes escaped twice); show arrows, never the raw entity text.
const pageLabel = (label: string) =>
    label
        .replace(/&amp;/g, '&')
        .replace('&laquo;', '‹')
        .replace('&raquo;', '›');
</script>

<template>
    <Head title="Staff directory" />
    <PageFrame>
        <PageHeader
            title="Staff directory"
            description="Operational identities and access within your authorised scope."
        >
            <template v-if="canCreate" #actions>
                <Button as-child
                    ><Link href="/staff/create"
                        ><Plus class="size-4" /> Create staff</Link
                    ></Button
                >
            </template>
        </PageHeader>

        <Card
            v-if="accountRequests && accountRequests.length"
            data-test="staff-account-requests"
        >
            <CardHeader>
                <CardTitle class="text-base"
                    >Staff accounts HR asked for</CardTitle
                >
                <CardDescription>
                    Candidates who passed and accepted. Create each account the
                    usual way with Create staff, then mark the request done.
                    Nothing is created from this list.
                </CardDescription>
            </CardHeader>
            <CardContent class="flex flex-col gap-3">
                <ul class="flex flex-col gap-2">
                    <li
                        v-for="request in accountRequests"
                        :key="request.id"
                        class="flex flex-col gap-2 rounded-lg border p-3 text-sm sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="flex min-w-0 flex-col">
                            <span class="font-medium break-words">{{
                                request.name
                            }}</span>
                            <span class="break-all text-muted-foreground">{{
                                request.email
                            }}</span>
                            <span class="text-muted-foreground"
                                >{{ request.position }} · {{ request.branch }} ·
                                asked on {{ request.requestedOn }} by
                                {{ request.requestedBy }}</span
                            >
                        </div>
                        <Button
                            variant="outline"
                            class="max-lg:min-h-11"
                            :aria-label="`Mark done: ${request.name}`"
                            data-test="staff-account-request-done"
                            @click="marking = request"
                            >Mark done</Button
                        >
                    </li>
                </ul>
            </CardContent>
        </Card>

        <Card
            v-if="locumSignIns && locumSignIns.requests.length"
            data-test="staff-locum-sign-ins"
        >
            <CardHeader>
                <CardTitle class="text-base"
                    >Locum sign-ins HR asked for</CardTitle
                >
                <CardDescription>
                    Create each account the usual way with Create staff, with
                    the Locum role only, then link it here. A locum sees only
                    their own approved shifts and the open shifts at their
                    branches. A locum doctor also gets the Resident Doctor role.
                </CardDescription>
                <p
                    class="text-sm text-muted-foreground"
                    data-test="locum-director-only"
                >
                    Only the Director can create a Locum account.
                </p>
            </CardHeader>
            <CardContent class="flex flex-col gap-3">
                <p
                    v-if="linkError"
                    role="alert"
                    class="text-sm text-destructive"
                    data-test="staff-locum-link-error"
                >
                    {{ linkError }}
                </p>
                <ul class="flex flex-col gap-2">
                    <li
                        v-for="request in locumSignIns.requests"
                        :key="request.id"
                        class="flex flex-col gap-3 rounded-lg border p-3 text-sm lg:flex-row lg:items-end lg:justify-between"
                    >
                        <div class="flex min-w-0 flex-col">
                            <span class="font-medium break-words">{{
                                request.name
                            }}</span>
                            <span class="break-all text-muted-foreground">{{
                                request.email
                            }}</span>
                            <span
                                class="text-muted-foreground"
                                data-test="staff-locum-role"
                                >{{ request.roleLabel }} · asked on
                                {{ request.requestedOn }} by
                                {{ request.requestedBy }}</span
                            >
                        </div>
                        <Button
                            v-if="request.account"
                            variant="outline"
                            class="max-lg:min-h-11"
                            :disabled="linking === request.id"
                            :aria-label="`Link ${request.account.name} to ${request.name}`"
                            data-test="staff-locum-link"
                            @click="linkLocum(request)"
                            >{{
                                linking === request.id
                                    ? 'Linking…'
                                    : `Link ${request.account.name}`
                            }}</Button
                        >
                        <p
                            v-else
                            class="text-muted-foreground lg:max-w-xs"
                            data-test="staff-locum-none"
                        >
                            {{ noAccountText(request) }}
                        </p>
                    </li>
                </ul>
            </CardContent>
        </Card>

        <OperationalConfirmDialog
            :open="marking !== null"
            :title="`Mark done: ${marking?.name ?? ''}?`"
            description="Only once you have created their staff account with Create staff. HR sees that the account exists."
            confirm-label="Mark done"
            cancel-label="Not yet"
            :processing="markProcessing"
            @update:open="(open) => !open && (marking = null)"
            @confirm="markDone"
        />

        <div
            class="grid min-w-0 items-start gap-4 xl:grid-cols-[minmax(300px,340px)_minmax(0,1fr)_minmax(260px,300px)]"
            data-test="staff-master-detail"
        >
            <section
                class="flex min-w-0 flex-col gap-3 rounded-[14px] bg-card p-3 shadow-card"
                aria-labelledby="staff-list-title"
            >
                <div class="flex items-center justify-between px-2 pt-1">
                    <h2
                        id="staff-list-title"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Staff
                    </h2>
                    <span
                        class="text-[12.5px] text-muted-foreground tabular-nums"
                        >{{ staff.data.length }} shown of
                        {{ staff.total }}</span
                    >
                </div>
                <form
                    class="flex flex-col gap-3"
                    @submit.prevent="applyFilters"
                >
                    <label class="relative">
                        <span class="sr-only">Search</span
                        ><Search
                            class="absolute top-3 left-3 size-4 text-muted-foreground lg:top-2.5"
                        />
                        <input
                            v-model="form.search"
                            class="h-11 w-full rounded-[10px] border border-input bg-field-fill pr-3 pl-9 text-sm outline-none focus:border-ring focus:ring-2 focus:ring-ring/20 lg:h-9"
                            placeholder="Name, email, staff number"
                        />
                    </label>
                    <div
                        class="flex flex-wrap gap-1.5"
                        role="group"
                        aria-label="Role"
                        data-test="staff-role-chips"
                    >
                        <button
                            v-for="chip in roleChips"
                            :key="chip.value"
                            type="button"
                            :aria-pressed="form.role === chip.value"
                            class="rounded-full px-3 py-1.5 text-[12.5px] transition-colors max-lg:min-h-11"
                            :class="
                                form.role === chip.value
                                    ? 'bg-card font-semibold text-foreground shadow-card ring-1 ring-input'
                                    : 'bg-muted text-foreground hover:bg-accent'
                            "
                            @click="pickRole(chip.value)"
                        >
                            {{ chip.label }}
                        </button>
                    </div>
                    <details class="group/more" data-test="staff-more-filters">
                        <summary
                            class="flex min-h-11 cursor-pointer items-center text-[12.5px] font-medium text-muted-foreground lg:min-h-8"
                        >
                            More filters
                        </summary>
                        <div
                            class="mt-2 grid gap-3 sm:grid-cols-2 xl:grid-cols-1"
                        >
                            <OperationalSelect
                                id="staff-filter-branch"
                                v-model="form.branch"
                                label="Branch"
                                :options="branchOptions"
                            />
                            <OperationalSelect
                                id="staff-filter-department"
                                v-model="form.department"
                                label="Department"
                                :options="departmentOptions"
                            />
                            <OperationalSelect
                                id="staff-filter-role"
                                v-model="form.role"
                                label="Role"
                                :options="roleOptions"
                            />
                            <OperationalSelect
                                id="staff-filter-status"
                                v-model="form.status"
                                label="Status"
                                :options="statusOptions"
                            />
                        </div>
                    </details>
                    <div class="flex gap-2">
                        <Button size="sm" type="submit" variant="outline"
                            >Apply</Button
                        >
                        <Button
                            size="sm"
                            type="button"
                            variant="outline"
                            aria-label="Clear filters"
                            @click="clearFilters"
                            ><X class="size-4"
                        /></Button>
                    </div>
                </form>

                <ul class="flex flex-col gap-0.5" data-test="staff-list">
                    <li v-for="member in staff.data" :key="member.id">
                        <button
                            type="button"
                            :aria-pressed="selected?.id === member.id"
                            class="flex min-h-12 w-full items-center gap-3 rounded-[14px] px-2 py-1.5 text-left transition-colors hover:bg-accent"
                            :class="
                                selected?.id === member.id &&
                                'bg-accent shadow-[inset_3px_0_0_0_var(--accent-blue)]'
                            "
                            @click="pick(member.id)"
                        >
                            <span
                                class="flex size-9 flex-none items-center justify-center rounded-full bg-muted text-[12.5px] font-semibold"
                                aria-hidden="true"
                                >{{ initials(member.name) }}</span
                            >
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-sm font-medium"
                                    >{{ member.name }}</span
                                >
                                <span
                                    class="block truncate text-[12.5px] text-muted-foreground"
                                    >{{ summaryLine(member) }}</span
                                >
                            </span>
                            <StatusBadge
                                v-if="!member.isActive"
                                status="inactive"
                                tone="neutral"
                                label="Inactive"
                            />
                        </button>
                    </li>
                    <li
                        v-if="staff.data.length === 0"
                        class="px-3 py-8 text-center text-sm text-muted-foreground"
                    >
                        No staff accounts match the current filters.
                    </li>
                </ul>

                <div
                    v-if="staff.last_page > 1"
                    class="flex flex-wrap items-center justify-between gap-2 border-t px-2 pt-3"
                >
                    <span class="text-[12.5px] text-muted-foreground"
                        >Showing {{ staff.from }}–{{ staff.to }} of
                        {{ staff.total }}</span
                    >
                    <div class="flex flex-wrap gap-1">
                        <template v-for="link in staff.links" :key="link.label">
                            <Button
                                v-if="link.url"
                                size="sm"
                                :variant="link.active ? 'default' : 'outline'"
                                as-child
                                ><Link
                                    :href="link.url"
                                    preserve-scroll
                                    preserve-state
                                    >{{ pageLabel(link.label) }}</Link
                                ></Button
                            >
                            <Button
                                v-else
                                size="sm"
                                variant="outline"
                                disabled
                                >{{ pageLabel(link.label) }}</Button
                            >
                        </template>
                    </div>
                </div>
                <Button
                    v-if="canCreate"
                    variant="secondary"
                    class="mt-1 min-h-11 w-full rounded-[12px] text-sm lg:min-h-10"
                    as-child
                    ><Link href="/staff/create">+ Add staff</Link></Button
                >
            </section>

            <div
                v-if="selected"
                class="flex min-w-0 flex-col gap-4"
                data-test="staff-detail"
                aria-live="polite"
            >
                <section
                    class="flex flex-wrap items-center gap-4 rounded-[14px] bg-card p-5 shadow-card"
                >
                    <span
                        class="flex size-14 flex-none items-center justify-center rounded-full bg-primary text-lg font-semibold text-primary-foreground"
                        aria-hidden="true"
                        >{{ initials(selected.name) }}</span
                    >
                    <div class="min-w-[200px] flex-1">
                        <h2
                            class="text-[22px] font-semibold tracking-[-0.02em] [overflow-wrap:anywhere]"
                        >
                            <Link
                                :href="profileHref(selected)"
                                class="hover:text-link hover:underline"
                                >{{ selected.name }}</Link
                            >
                        </h2>
                        <p
                            class="text-[13px] [overflow-wrap:anywhere] text-muted-foreground"
                        >
                            {{ selected.email
                            }}<template v-if="selected.staffNumber">
                                · {{ selected.staffNumber }}</template
                            ><template v-if="detail?.createdAt">
                                · Staff since
                                {{ formatDate(detail.createdAt) }}</template
                            >
                        </p>
                    </div>
                    <StatusBadge
                        :status="selected.isActive ? 'active' : 'inactive'"
                        :tone="selected.isActive ? 'success' : 'neutral'"
                        :label="selected.isActive ? 'Active' : 'Inactive'"
                    />
                    <Button
                        variant="outline"
                        size="icon"
                        as-child
                        class="max-lg:size-11"
                        ><Link :href="profileHref(selected)"
                            ><ChevronRight class="size-4" /><span
                                class="sr-only"
                                >Open {{ selected.name }}</span
                            ></Link
                        ></Button
                    >
                </section>

                <section
                    class="flex flex-col gap-3 rounded-[14px] bg-card p-5 shadow-card"
                >
                    <h3 class="text-[17px] font-semibold">Roles</h3>
                    <ul
                        class="grid grid-cols-[repeat(auto-fill,minmax(11rem,1fr))] gap-2"
                        aria-label="Roles held"
                    >
                        <li
                            v-for="role in allRoles(selected)"
                            :key="role"
                            class="flex min-h-11 items-center gap-2.5 rounded-[12px] border px-3 text-sm"
                            :class="
                                selected.roles.includes(role)
                                    ? 'bg-muted font-medium'
                                    : 'text-foreground'
                            "
                        >
                            <span
                                class="flex size-[18px] flex-none items-center justify-center rounded-[5px] border"
                                :class="
                                    selected.roles.includes(role)
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-input'
                                "
                                aria-hidden="true"
                                ><Check
                                    v-if="selected.roles.includes(role)"
                                    class="size-3"
                            /></span>
                            <span class="min-w-0 leading-tight">{{
                                formatRoleLabel(role)
                            }}</span>
                            <span class="sr-only">{{
                                selected.roles.includes(role)
                                    ? 'held'
                                    : 'not held'
                            }}</span>
                        </li>
                    </ul>
                    <p class="text-[12.5px] text-muted-foreground">
                        View only: these boxes show the roles held and cannot be
                        ticked. Roles are changed on the person's page, where
                        the existing checks apply (no self-escalation, and a
                        role you do not hold yourself cannot be given).
                    </p>
                </section>

                <section
                    class="flex flex-col gap-1 rounded-[14px] bg-card p-5 shadow-card"
                >
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-[17px] font-semibold">Branches</h3>
                        <Link
                            v-if="canCreate"
                            :href="profileHref(selected)"
                            class="inline-flex min-h-11 items-center text-[13px] font-medium lg:min-h-8"
                            >+ Add assignment</Link
                        >
                    </div>
                    <p class="text-[12.5px] text-muted-foreground">
                        Current effective assignments shown
                    </p>
                    <ul v-if="selected.currentAssignments.length">
                        <li
                            v-for="assignment in selected.currentAssignments"
                            :key="assignment.id"
                            class="flex min-h-13 items-center gap-3 border-b py-2 last:border-b-0"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-medium">{{
                                    assignment.branch.name
                                }}</span>
                                <span
                                    class="text-[12.5px] text-muted-foreground"
                                    >From {{ formatDate(assignment.validFrom)
                                    }}{{
                                        assignment.validUntil
                                            ? ` to ${formatDate(assignment.validUntil)}`
                                            : ', no end date'
                                    }}</span
                                >
                            </span>
                            <StatusBadge
                                v-if="assignment.isPrimary"
                                status="primary"
                                tone="success"
                                label="Primary"
                            />
                            <StatusBadge
                                v-else
                                status="extra"
                                tone="neutral"
                                label="Extra"
                            />
                        </li>
                    </ul>
                    <p v-else class="pt-2 text-[13px] text-warning">
                        No current assignment
                    </p>
                </section>

                <section
                    class="flex flex-col gap-1 rounded-[14px] bg-card p-5 shadow-card"
                >
                    <h3 class="text-[17px] font-semibold">Employment</h3>
                    <div
                        class="flex min-h-12 items-center justify-between gap-3 border-b text-sm"
                    >
                        <span class="text-muted-foreground">Department</span>
                        <span class="font-medium">{{
                            selected.department ?? 'Not assigned'
                        }}</span>
                    </div>
                    <div
                        class="flex min-h-12 items-center justify-between gap-3 text-sm"
                    >
                        <span class="text-muted-foreground">Job title</span>
                        <span class="text-right font-medium">{{
                            selected.jobTitle ?? 'No job title'
                        }}</span>
                    </div>
                </section>

                <section
                    v-if="detail"
                    class="flex flex-col gap-1 rounded-[14px] bg-card p-5 shadow-card"
                    data-test="staff-signin"
                >
                    <h3 class="text-[17px] font-semibold">Sign-in</h3>
                    <div
                        class="flex min-h-12 items-center justify-between gap-3 border-b text-sm"
                    >
                        <span
                            ><span class="block">Google</span
                            ><span class="text-[12.5px] text-muted-foreground"
                                >Only an existing active account can sign
                                in</span
                            ></span
                        >
                        <span class="text-right text-muted-foreground">{{
                            detail.signInConfiguration === 'google_linked'
                                ? 'Linked'
                                : detail.signInConfiguration ===
                                    'google_awaiting_first_sign_in'
                                  ? 'Awaiting first sign-in'
                                  : 'Not linked'
                        }}</span>
                    </div>
                    <div
                        class="flex min-h-12 items-center justify-between gap-3 text-sm"
                    >
                        <span
                            ><span class="block">Password</span
                            ><span class="text-[12.5px] text-muted-foreground"
                                >Set by the person; never shown</span
                            ></span
                        >
                        <span class="text-right text-muted-foreground">{{
                            detail.signInConfiguration === 'password'
                                ? 'Set'
                                : '—'
                        }}</span>
                    </div>
                </section>
            </div>

            <div class="flex min-w-0 flex-col gap-4">
                <aside
                    v-if="detail && detail.recentAudit !== null"
                    class="flex min-w-0 flex-col gap-1 rounded-[14px] bg-card p-4 shadow-card"
                    aria-labelledby="staff-recent-access"
                    data-test="staff-recent-access"
                >
                    <h3
                        id="staff-recent-access"
                        class="mb-1.5 text-[15px] font-semibold"
                    >
                        Recent access changes
                    </h3>
                    <ul v-if="detail.recentAudit.length">
                        <li
                            v-for="entry in detail.recentAudit"
                            :key="entry.id"
                            class="flex gap-2.5 border-b py-2 last:border-b-0"
                        >
                            <span
                                class="mt-1.5 size-2 flex-none rounded-full bg-muted-foreground"
                                aria-hidden="true"
                            ></span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-[13px] font-medium">{{
                                    formatAuditEventLabel(
                                        entry.event,
                                        entry.roleNames,
                                    )
                                }}</span>
                                <span
                                    class="text-[12.5px] text-muted-foreground tabular-nums"
                                    >{{ entry.actor ?? 'System' }} ·
                                    {{ formatDateTime(entry.occurredAt) }}</span
                                >
                            </span>
                        </li>
                    </ul>
                    <p v-else class="text-[13px] text-muted-foreground">
                        No access changes recorded yet.
                    </p>
                </aside>
                <aside
                    class="flex min-w-0 flex-col gap-2 rounded-[14px] bg-card p-4 shadow-card"
                    aria-labelledby="staff-rules"
                    data-test="staff-rules"
                >
                    <h3 id="staff-rules" class="mb-1 text-[15px] font-semibold">
                        Rules
                    </h3>
                    <p
                        v-for="rule in rules"
                        :key="rule"
                        class="rounded-[12px] bg-muted/60 px-3 py-2 text-[13px]"
                    >
                        {{ rule }}
                    </p>
                </aside>
            </div>
        </div>
    </PageFrame>
</template>
