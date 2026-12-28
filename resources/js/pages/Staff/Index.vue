<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronRight, Plus, Search } from '@lucide/vue';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import StaffAccessTabs from '@/components/staff/StaffAccessTabs.vue';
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
import { OperationalTabs } from '@/components/ui/tabs';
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
// Page review 139: filters apply as soon as they change; the search waits until typing pauses (Enter applies at once).
// Clear all sends one request itself, so the watchers skip the changes it makes.
let clearing = false;
watch(
    () => [form.status, form.role, form.branch, form.department],
    () => !clearing && applyFilters(),
);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => form.search,
    () => {
        clearTimeout(searchTimer);

        if (clearing) {
            return;
        }

        searchTimer = setTimeout(applyFilters, 400);
    },
);
const hasFilters = computed(() =>
    Object.values(form).some((value) => value !== ''),
);
const clearFilters = () => {
    Object.assign(form, {
        search: '',
        branch: '',
        department: '',
        role: '',
        status: '',
    });
    clearing = true;
    applyFilters();
    void nextTick(() => (clearing = false));
};

// Page review 139 (layout C): the helpful info column can be hidden; the person's details sit under section tabs.
const showPanel = ref(true);
// Recent access changes is the helpful column; people who may not read the audit log get none (null from the server).
const hasHelpfulInfo = computed(
    () => !!props.selectedDetail && props.selectedDetail.recentAudit !== null,
);
const detailTab = ref('roles');
const detailTabs = computed(() => [
    { value: 'roles', label: 'Roles and branches' },
    { value: 'employment', label: 'Employment' },
    ...(props.selectedDetail ? [{ value: 'signin', label: 'Sign-in' }] : []),
]);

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
// The paginator sends labels as HTML entities (sometimes escaped twice); show arrows, never the raw entity text.
const pageLabel = (label: string) =>
    label
        .replace(/&amp;/g, '&')
        .replace('&laquo;', '‹')
        .replace('&raquo;', '›');
</script>

<template>
    <Head title="Staff & access" />
    <PageFrame>
        <!-- Page review 139 (owner, 8 Dec 2026, layout C): the Staff & access hub. The branch shows under the title
             (PageHeader); one Create staff button; the helpful info column can be hidden. -->
        <PageHeader title="Staff & access">
            <template v-if="canCreate" #actions>
                <Button as-child
                    ><Link href="/staff/create"
                        ><Plus class="size-4" /> Create staff</Link
                    ></Button
                >
            </template>
        </PageHeader>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <StaffAccessTabs current="staff" />
            <Button
                v-if="hasHelpfulInfo"
                type="button"
                variant="ghost"
                class="rounded-full bg-muted px-4 text-[13px] max-xl:hidden"
                :aria-expanded="showPanel ? 'true' : 'false'"
                aria-controls="staff-helpful-info"
                data-test="staff-helpful-toggle"
                @click="showPanel = !showPanel"
                >{{
                    showPanel ? 'Hide helpful info' : 'Show helpful info'
                }}</Button
            >
        </div>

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
                        class="flex flex-col gap-2 rounded-xl bg-muted/50 p-3 text-sm sm:flex-row sm:items-center sm:justify-between"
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
                        class="flex flex-col gap-3 rounded-xl bg-muted/50 p-3 text-sm lg:flex-row lg:items-end lg:justify-between"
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
            title="Mark this as done?"
            description="Only once you have created their staff account with Create staff. HR sees that the account exists."
            :hero="{
                label: 'Staff account',
                value: marking?.name,
                detail: `Asked by ${marking?.requestedBy ?? ''}`,
            }"
            confirm-label="Mark done"
            cancel-label="Not yet"
            :processing="markProcessing"
            @update:open="(open) => !open && (marking = null)"
            @confirm="markDone"
        />

        <div
            class="grid min-w-0 items-start gap-5 lg:grid-cols-[minmax(300px,360px)_minmax(0,1fr)]"
            :class="
                hasHelpfulInfo && showPanel
                    ? 'xl:grid-cols-[minmax(280px,320px)_minmax(0,1fr)_minmax(250px,290px)] 2xl:grid-cols-[minmax(300px,360px)_minmax(0,1fr)_minmax(270px,320px)]'
                    : ''
            "
            data-test="staff-master-detail"
        >
            <section
                class="flex min-w-0 flex-col gap-4 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                aria-labelledby="staff-list-title"
            >
                <div class="flex items-baseline justify-between gap-3">
                    <h2
                        id="staff-list-title"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Staff
                    </h2>
                    <span class="text-[13px] text-muted-foreground tabular-nums"
                        >{{ staff.total }} in all</span
                    >
                </div>
                <form
                    class="flex flex-col gap-3"
                    @submit.prevent="applyFilters"
                >
                    <label class="relative">
                        <span class="sr-only">Search</span
                        ><Search
                            class="absolute top-1/2 left-4 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            v-model="form.search"
                            type="search"
                            class="h-11 w-full rounded-full border border-input bg-field-fill pr-4 pl-10 text-[14px] outline-none focus:border-ring focus:ring-2 focus:ring-ring/30"
                            placeholder="Name, email, staff number"
                            data-test="staff-search"
                        />
                    </label>
                    <div
                        class="grid grid-cols-2 gap-3"
                        data-test="staff-filters"
                    >
                        <OperationalSelect
                            id="staff-filter-status"
                            v-model="form.status"
                            label="Status"
                            :options="statusOptions"
                        />
                        <OperationalSelect
                            id="staff-filter-role"
                            v-model="form.role"
                            label="Role"
                            :options="roleOptions"
                        />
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
                    </div>
                    <p
                        class="flex flex-wrap items-center gap-x-2 text-[13px] text-muted-foreground"
                        data-test="staff-showing"
                    >
                        <span class="tabular-nums"
                            >Showing {{ staff.data.length }} of
                            {{ staff.total }}</span
                        >
                        <template v-if="hasFilters">
                            <span aria-hidden="true">·</span>
                            <button
                                type="button"
                                class="inline-flex min-h-11 items-center font-medium text-link hover:underline lg:min-h-0"
                                @click="clearFilters"
                            >
                                Clear all
                            </button>
                        </template>
                    </p>
                </form>
                <ul class="flex flex-col gap-1" data-test="staff-list">
                    <li v-for="member in staff.data" :key="member.id">
                        <button
                            type="button"
                            :aria-pressed="selected?.id === member.id"
                            class="flex min-h-14 w-full items-center gap-3 rounded-2xl px-3 py-2 text-left transition-colors hover:bg-muted"
                            :class="selected?.id === member.id && 'row-chosen'"
                            @click="pick(member.id)"
                        >
                            <span
                                class="flex size-10 flex-none items-center justify-center rounded-full bg-muted text-[13px] font-semibold"
                                :class="
                                    selected?.id === member.id &&
                                    'bg-primary text-primary-foreground'
                                "
                                aria-hidden="true"
                                >{{ initials(member.name) }}</span
                            >
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-[14.5px]"
                                    :class="
                                        selected?.id === member.id
                                            ? 'font-semibold'
                                            : 'font-medium'
                                    "
                                    >{{ member.name }}</span
                                >
                                <span
                                    class="block truncate text-[13px] text-muted-foreground"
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
                    class="flex flex-wrap items-center justify-between gap-2 border-t pt-3"
                >
                    <span class="text-[13px] text-muted-foreground"
                        >{{ staff.from }}–{{ staff.to }} of
                        {{ staff.total }}</span
                    >
                    <div class="flex flex-wrap gap-1">
                        <template v-for="link in staff.links" :key="link.label">
                            <Button
                                v-if="link.url"
                                size="sm"
                                :variant="link.active ? 'default' : 'outline'"
                                class="rounded-full"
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
                                class="rounded-full"
                                disabled
                                >{{ pageLabel(link.label) }}</Button
                            >
                        </template>
                    </div>
                </div>
            </section>
            <div
                v-if="selected"
                class="flex min-w-0 flex-col gap-5"
                data-test="staff-detail"
                aria-live="polite"
            >
                <!-- The blue top card: the person and their key figures; Open profile is the main step. -->
                <section
                    class="flex flex-col gap-5 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-5 shadow-card sm:p-6 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.28),rgba(10,132,255,0.08))] dark:ring-1 dark:ring-white/5"
                    data-test="staff-record-card"
                >
                    <div class="flex flex-wrap items-center gap-4">
                        <span
                            class="flex size-14 flex-none items-center justify-center rounded-full bg-primary text-lg font-semibold text-primary-foreground"
                            aria-hidden="true"
                            >{{ initials(selected.name) }}</span
                        >
                        <div class="min-w-[200px] flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2
                                    class="text-[22px] font-semibold tracking-[-0.02em] [overflow-wrap:anywhere]"
                                >
                                    {{ selected.name }}
                                </h2>
                                <StatusBadge
                                    :status="
                                        selected.isActive
                                            ? 'active'
                                            : 'inactive'
                                    "
                                    :tone="
                                        selected.isActive
                                            ? 'success'
                                            : 'neutral'
                                    "
                                    :label="
                                        selected.isActive
                                            ? 'Active'
                                            : 'Inactive'
                                    "
                                />
                            </div>
                            <p
                                class="mt-0.5 text-[13.5px] [overflow-wrap:anywhere] text-muted-foreground"
                            >
                                {{ selected.email
                                }}<template v-if="selected.staffNumber">
                                    · {{ selected.staffNumber }}</template
                                >
                            </p>
                        </div>
                        <Button as-child class="rounded-full max-lg:min-h-11"
                            ><Link :href="profileHref(selected)"
                                >Open profile
                                <ChevronRight class="size-4" /><span
                                    class="sr-only"
                                    >: {{ selected.name }}</span
                                ></Link
                            ></Button
                        >
                    </div>
                    <dl
                        class="grid grid-cols-3 gap-3"
                        data-test="staff-record-tiles"
                    >
                        <div class="rounded-2xl bg-card/70 px-4 py-3">
                            <dd class="text-[22px] font-semibold tabular-nums">
                                {{ selected.roles.length }}
                            </dd>
                            <dt class="text-[13px] text-muted-foreground">
                                {{
                                    selected.roles.length === 1
                                        ? 'Role'
                                        : 'Roles'
                                }}
                            </dt>
                        </div>
                        <div class="rounded-2xl bg-card/70 px-4 py-3">
                            <dd class="text-[22px] font-semibold tabular-nums">
                                {{ selected.currentAssignments.length }}
                            </dd>
                            <dt class="text-[13px] text-muted-foreground">
                                {{
                                    selected.currentAssignments.length === 1
                                        ? 'Branch'
                                        : 'Branches'
                                }}
                            </dt>
                        </div>
                        <div class="rounded-2xl bg-card/70 px-4 py-3">
                            <dd
                                class="text-[17px] leading-[33px] font-semibold"
                            >
                                {{
                                    detail?.createdAt
                                        ? formatDate(detail.createdAt)
                                        : '—'
                                }}
                            </dd>
                            <dt class="text-[13px] text-muted-foreground">
                                Staff since
                            </dt>
                        </div>
                    </dl>
                </section>
                <section
                    class="flex flex-col gap-4 rounded-2xl bg-card p-5 shadow-card sm:p-6 dark:ring-1 dark:ring-white/5"
                    data-test="staff-detail-sections"
                >
                    <OperationalTabs
                        v-model="detailTab"
                        :tabs="detailTabs"
                        label="Staff details"
                        variant="pill"
                    />
                    <div
                        v-show="detailTab === 'roles'"
                        role="tabpanel"
                        aria-label="Roles and branches"
                        class="flex flex-col gap-5"
                    >
                        <div>
                            <h3 class="mb-2.5 text-[15px] font-semibold">
                                Roles held
                            </h3>
                            <ul
                                v-if="selected.roles.length"
                                class="flex flex-wrap gap-2"
                                aria-label="Roles held"
                            >
                                <li
                                    v-for="role in selected.roles"
                                    :key="role"
                                    class="inline-flex min-h-9 items-center rounded-full bg-[rgba(0,122,255,0.10)] px-4 text-[14px] font-medium text-[#0062cc] dark:bg-[rgba(10,132,255,0.2)] dark:text-[#64b5ff]"
                                >
                                    {{ formatRoleLabel(role) }}
                                </li>
                            </ul>
                            <p v-else class="text-[14px] text-warning">
                                No roles
                            </p>
                        </div>
                        <div>
                            <div
                                class="mb-1 flex items-center justify-between gap-3"
                            >
                                <h3 class="text-[15px] font-semibold">
                                    Branches
                                </h3>
                                <Link
                                    v-if="canCreate"
                                    :href="profileHref(selected)"
                                    class="inline-flex min-h-11 items-center text-[13.5px] font-medium text-link hover:underline lg:min-h-8"
                                    >+ Add assignment</Link
                                >
                            </div>
                            <ul
                                v-if="selected.currentAssignments.length"
                                class="divide-y"
                            >
                                <li
                                    v-for="assignment in selected.currentAssignments"
                                    :key="assignment.id"
                                    class="flex min-h-14 items-center gap-3 py-2.5"
                                >
                                    <span class="min-w-0 flex-1">
                                        <span
                                            class="block text-[14.5px] font-medium"
                                            >{{ assignment.branch.name }}</span
                                        >
                                        <span
                                            class="text-[13px] text-muted-foreground"
                                            >From
                                            {{ formatDate(assignment.validFrom)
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
                            <p v-else class="pt-2 text-[14px] text-warning">
                                No current assignment
                            </p>
                        </div>
                        <p class="text-[13px] text-muted-foreground">
                            Roles and branches are changed on the person's page.
                        </p>
                    </div>
                    <div
                        v-show="detailTab === 'employment'"
                        role="tabpanel"
                        aria-label="Employment"
                        class="divide-y"
                    >
                        <div
                            class="flex min-h-13 items-center justify-between gap-3 py-2 text-[14.5px]"
                        >
                            <span class="text-muted-foreground"
                                >Department</span
                            >
                            <span class="text-right font-medium">{{
                                selected.department ?? 'Not assigned'
                            }}</span>
                        </div>
                        <div
                            class="flex min-h-13 items-center justify-between gap-3 py-2 text-[14.5px]"
                        >
                            <span class="text-muted-foreground">Job title</span>
                            <span class="text-right font-medium">{{
                                selected.jobTitle ?? 'No job title'
                            }}</span>
                        </div>
                    </div>
                    <div
                        v-if="detail"
                        v-show="detailTab === 'signin'"
                        role="tabpanel"
                        aria-label="Sign-in"
                        class="divide-y"
                        data-test="staff-signin"
                    >
                        <div
                            class="flex min-h-14 items-center justify-between gap-3 py-2 text-[14.5px]"
                        >
                            <span
                                ><span class="block">Google</span
                                ><span class="text-[13px] text-muted-foreground"
                                    >Only an existing active account can sign
                                    in</span
                                ></span
                            >
                            <span class="text-right font-medium">{{
                                detail.signInConfiguration === 'google_linked'
                                    ? 'Linked'
                                    : detail.signInConfiguration ===
                                        'google_awaiting_first_sign_in'
                                      ? 'Awaiting first sign-in'
                                      : 'Not linked'
                            }}</span>
                        </div>
                        <div
                            class="flex min-h-14 items-center justify-between gap-3 py-2 text-[14.5px]"
                        >
                            <span
                                ><span class="block">Password</span
                                ><span class="text-[13px] text-muted-foreground"
                                    >Set by the person; never shown</span
                                ></span
                            >
                            <span class="text-right font-medium">{{
                                detail.signInConfiguration === 'password'
                                    ? 'Set'
                                    : '—'
                            }}</span>
                        </div>
                    </div>
                </section>
            </div>
            <Transition name="helpful-panel">
                <aside
                    v-if="hasHelpfulInfo && showPanel"
                    id="staff-helpful-info"
                    aria-label="Helpful information"
                    class="flex min-w-0 flex-col gap-5 lg:col-span-2 xl:col-span-1"
                >
                    <section
                        class="flex min-w-0 flex-col gap-1 rounded-2xl bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5"
                        aria-labelledby="staff-recent-access"
                        data-test="staff-recent-access"
                    >
                        <h3
                            id="staff-recent-access"
                            class="mb-2 text-[15px] font-semibold"
                        >
                            Recent access changes
                        </h3>
                        <ol
                            v-if="detail?.recentAudit?.length"
                            class="flex flex-col"
                        >
                            <li
                                v-for="entry in detail.recentAudit"
                                :key="entry.id"
                                class="relative flex gap-3 pb-4 last:pb-0"
                            >
                                <span
                                    class="mt-1.5 size-2.5 flex-none rounded-full bg-accent-blue"
                                    aria-hidden="true"
                                ></span>
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="block text-[14px] font-medium"
                                        >{{
                                            formatAuditEventLabel(
                                                entry.event,
                                                entry.roleNames,
                                            )
                                        }}</span
                                    >
                                    <span
                                        class="text-[13px] text-muted-foreground tabular-nums"
                                        >{{ entry.actor ?? 'System' }} ·
                                        {{
                                            formatDateTime(entry.occurredAt)
                                        }}</span
                                    >
                                </span>
                            </li>
                        </ol>
                        <p
                            v-else-if="detail"
                            class="text-[14px] text-muted-foreground"
                        >
                            No access changes recorded yet.
                        </p>
                        <p v-else class="text-[14px] text-muted-foreground">
                            Loading…
                        </p>
                    </section>
                </aside>
            </Transition>
        </div>
    </PageFrame>
</template>
