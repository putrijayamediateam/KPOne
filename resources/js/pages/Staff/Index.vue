<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Plus, Search } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import StaffBody from '@/components/staff/StaffBody.vue';
import StaffForm from '@/components/staff/StaffForm.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import { OperationalTabs } from '@/components/ui/tabs';
import { formatRoleLabel } from '@/lib/displayLabels';
import { initials } from '@/lib/hr-ui';
import type {
    PaginatedStaff,
    StaffAssignment,
    StaffDetail,
    StaffOptions,
} from '@/types';

// Staff (owner pick A, 31 Dec 2026): the list, one person, Edit staff and New staff on one page. The list is left and the
// chosen person right; on a phone the person opens in the blue-card pop-up.
defineOptions({
    layout: { breadcrumbs: [{ title: 'Staff', href: '/staff' }] },
});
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
const props = defineProps<{
    staff: PaginatedStaff;
    /** The chosen person; the server falls back to the first row. */
    selectedDetail?: StaffDetail | null;
    filters: {
        search?: string;
        branch?: string;
        department?: string;
        role?: string;
        status?: string;
    };
    filterOptions: StaffOptions;
    canCreate: boolean;
    /** What the forms offer; null for a person who may only look. */
    options: StaffOptions | null;
    today: string;
    /** The older addresses (/staff/create, /staff/5, /staff/5/edit) open the page at that form or person. */
    open: 'view' | 'create' | 'edit' | null;
    // HR-17e and HR-15a: what HR asked for; null for anyone who may not create staff accounts.
    accountRequests?: AccountRequest[] | null;
    locumSignIns?: { requests: LocumSignIn[] } | null;
}>();

const form = reactive({
    search: props.filters.search ?? '',
    role: props.filters.role ?? '',
    branch: props.filters.branch ?? '',
    department: props.filters.department ?? '',
    status: props.filters.status ?? '',
});
const on = computed(() => Object.values(form).some(Boolean));
const visit = (
    extra: Record<string, string | number> = {},
    options: {
        only?: string[];
        onSuccess?: () => void;
        onFinish?: () => void;
    } = {},
) =>
    router.get(
        '/staff',
        {
            ...Object.fromEntries(
                Object.entries(form).filter(([, value]) => value),
            ),
            ...extra,
        },
        {
            preserveScroll: true,
            preserveState: true,
            replace: true,
            ...options,
        },
    );
let timer: ReturnType<typeof setTimeout> | undefined;
watch(form, () => {
    clearTimeout(timer);
    timer = setTimeout(() => visit(), 300);
});
const clear = () =>
    Object.assign(form, {
        search: '',
        role: '',
        branch: '',
        department: '',
        status: '',
    });
const all = (label: string, list: Array<{ value: string; label: string }>) => [
    { value: '', label },
    ...list,
];
const named = (list: Array<{ id: number; name: string }>) =>
    list.map((x) => ({ value: String(x.id), label: x.name }));

const person = computed(() => props.selectedDetail ?? null);
const hero = computed(() => ({
    label: person.value?.roles.map(formatRoleLabel).join(', ') || 'No role',
    value: person.value?.name ?? '',
    detail: [
        person.value?.staffNumber,
        person.value?.isActive ? 'Active' : 'Inactive',
    ]
        .filter(Boolean)
        .join(' · '),
}));

type Mode = null | 'view' | 'create' | 'edit' | 'roles' | 'branch' | 'status';
const wide = () => typeof window === 'undefined' || window.innerWidth >= 1024;
const mode = ref<Mode>(props.open === 'view' && wide() ? null : props.open);
const assignment = ref<StaffAssignment | null>(null);
const picking = ref<number | null>(null);
const chosen = computed(() => picking.value ?? person.value?.id);
const pick = (id: number) => {
    picking.value = id;
    visit(
        { page: props.staff.current_page, selected: id },
        {
            only: ['selectedDetail', 'options'],
            onSuccess: () => {
                if (!wide()) {
                    mode.value = 'view';
                }
            },
            onFinish: () => (picking.value = null),
        },
    );
};
const back = () =>
    (mode.value = mode.value !== 'create' && !wide() ? 'view' : null);
// A save answers with that person's own address; when the list was filtered, put the filter back.
const saved = () => {
    back();

    if (on.value && person.value) {
        visit({ selected: person.value.id });
    }
};
const branch = (x: StaffAssignment | null) => {
    assignment.value = x;
    mode.value = 'branch';
};
const status = useForm({ is_active: true });
const flip = () => {
    status.is_active = !person.value?.isActive;
    status.patch(`/staff/${person.value?.id}/status`, {
        preserveScroll: true,
        onSuccess: saved,
    });
};

type Request = {
    id: string;
    name: string;
    email: string;
    requestedOn: string;
    requestedBy: string;
    lockVersion: number;
    kind: 'account' | 'locum';
    line: string;
    account: { id: string; name: string } | null;
    waiting: string;
};
const requests = computed<Request[]>(() => [
    ...(props.accountRequests ?? []).map((r) => ({
        ...r,
        kind: 'account' as const,
        line: `${r.position} · ${r.branch}`,
        account: null,
        waiting: '',
    })),
    ...(props.locumSignIns?.requests ?? []).map((r) => ({
        ...r,
        kind: 'locum' as const,
        // The account must hold exactly these roles before it can be linked.
        line:
            r.role === 'locum_doctor'
                ? 'Roles: Locum, Resident Doctor'
                : 'Role: Locum',
        waiting: r.canCreate
            ? 'Account not created yet'
            : 'Director creates this account',
    })),
]);
const tab = ref('staff');
watch(
    () => requests.value.length,
    (count) => {
        if (!count) {
            tab.value = 'staff';
        }
    },
);
const handled = ref<Request | null>(null);
const key = ref('');
const settling = ref(false);
const page = usePage();
const settleError = computed(() => {
    const e = (page.props.errors ?? {}) as Record<string, string | undefined>;

    return e.user_id ?? e.request ?? e.records ?? '';
});
const handle = (request: Request) => {
    handled.value = request;
    key.value = crypto.randomUUID();
};
const settle = () => {
    const request = handled.value;

    if (!request) {
        return;
    }

    settling.value = true;
    router.post(
        request.kind === 'account'
            ? `/staff/account-requests/${request.id}/done`
            : `/staff/locum-sign-ins/${request.id}/link`,
        {
            ...(request.account ? { user_id: request.account.id } : {}),
            expected_lock_version: request.lockVersion,
            idempotency_key: key.value,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (handled.value = null),
            onFinish: () => (settling.value = false),
        },
    );
};
const card = 'rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5';
const line =
    'focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
const small = 'min-h-10 text-[14px] font-medium hover:underline';
</script>

<template>
    <Head title="Staff" />
    <PageFrame>
        <PageHeader title="Staff" />
        <Teleport v-if="canCreate" defer to="#settings-actions"
            ><Button @click="mode = 'create'"
                ><Plus class="size-4" />Create staff</Button
            ></Teleport
        >
        <OperationalTabs
            v-if="requests.length"
            v-model="tab"
            :tabs="[
                { value: 'staff', label: 'Staff' },
                {
                    value: 'requests',
                    label: 'HR requests',
                    count: requests.length,
                },
            ]"
            label="Staff"
            variant="underline"
        />
        <template v-if="tab === 'staff'">
            <div
                class="grid grid-cols-2 items-center gap-2"
                :class="
                    on
                        ? 'lg:grid-cols-[minmax(0,1.6fr)_repeat(4,minmax(0,1fr))_auto]'
                        : 'lg:grid-cols-[minmax(0,1.6fr)_repeat(4,minmax(0,1fr))]'
                "
                role="group"
                aria-label="Filters"
            >
                <div class="relative max-lg:col-span-2">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    /><input
                        v-model="form.search"
                        type="search"
                        aria-label="Search"
                        placeholder="Search name, email or staff number"
                        class="h-11 w-full rounded-[10px] border border-input bg-card pr-3 pl-9 text-[14px] outline-none focus:border-ring focus:ring-2 focus:ring-ring/20 lg:h-10"
                    />
                </div>
                <OperationalSelect
                    v-model="form.role"
                    label="Role"
                    :options="
                        all(
                            'All roles',
                            filterOptions.roles.map((r) => ({
                                value: r,
                                label: formatRoleLabel(r),
                            })),
                        )
                    "
                />
                <OperationalSelect
                    v-model="form.branch"
                    label="Branch"
                    :options="
                        all('All branches', named(filterOptions.branches))
                    "
                />
                <OperationalSelect
                    v-model="form.department"
                    label="Department"
                    :options="
                        all('All departments', named(filterOptions.departments))
                    "
                />
                <OperationalSelect
                    v-model="form.status"
                    label="Status"
                    :options="
                        all('Any status', [
                            { value: 'active', label: 'Active' },
                            { value: 'inactive', label: 'Inactive' },
                        ])
                    "
                />
                <button
                    v-if="on"
                    type="button"
                    class="min-h-9 px-1 text-left text-[13px] font-medium text-link hover:underline"
                    @click="clear"
                >
                    Clear
                </button>
            </div>
            <div
                class="grid items-start gap-5 lg:grid-cols-[340px_minmax(0,1fr)]"
                data-test="staff-directory"
            >
                <section :class="card" class="min-w-0 p-2" aria-label="Staff">
                    <p
                        v-if="!staff.data.length"
                        class="py-8 text-center text-[14px] text-muted-foreground"
                    >
                        No staff found.
                    </p>
                    <button
                        v-for="m in staff.data"
                        :key="m.id"
                        type="button"
                        :aria-pressed="m.id === chosen"
                        class="flex min-h-14 w-full items-center gap-3 rounded-[12px] py-1.5 pr-3 pl-4 text-left hover:bg-muted"
                        :class="[line, m.id === chosen && 'lg:row-chosen']"
                        @click="pick(m.id)"
                    >
                        <span
                            class="flex size-9 flex-none items-center justify-center rounded-full bg-muted text-[12px] font-semibold text-muted-foreground"
                            aria-hidden="true"
                            >{{ initials(m.name) }}</span
                        >
                        <span class="min-w-0 flex-1"
                            ><span
                                class="block truncate text-[14px] font-semibold"
                                >{{ m.name }}</span
                            ><span
                                class="block truncate text-[13px] text-muted-foreground"
                                >{{
                                    [
                                        m.roles.map(formatRoleLabel).join(', '),
                                        m.primaryBranch?.name,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}</span
                            ></span
                        >
                        <span
                            v-if="!m.isActive"
                            class="text-[13px] font-medium text-muted-foreground"
                            >Inactive</span
                        >
                    </button>
                    <div
                        class="mt-2 flex items-center justify-between gap-2 border-t px-2 pt-3 pb-1"
                    >
                        <span
                            class="text-[13px] text-muted-foreground tabular-nums"
                            >{{ staff.from ?? 0 }} to {{ staff.to ?? 0 }} of
                            {{ staff.total }}</span
                        ><span class="flex gap-2"
                            ><Button
                                v-if="staff.current_page > 1"
                                variant="outline"
                                @click="visit({ page: staff.current_page - 1 })"
                                >Previous</Button
                            ><Button
                                v-if="staff.current_page < staff.last_page"
                                variant="outline"
                                @click="visit({ page: staff.current_page + 1 })"
                                >Next</Button
                            ></span
                        >
                    </div>
                </section>
                <section
                    v-if="person"
                    :class="card"
                    class="flex min-w-0 flex-col gap-3 p-5 max-lg:hidden lg:sticky lg:top-4"
                    :aria-label="person.name"
                >
                    <ConfirmHero v-bind="hero" />
                    <div><StaffBody :person="person" @branch="branch" /></div>
                    <div
                        v-if="
                            person.can.update ||
                            person.can.manageRoles ||
                            person.can.manageStatus
                        "
                        class="flex flex-wrap items-center gap-x-5 gap-y-2 border-t pt-3"
                    >
                        <Button
                            v-if="person.can.update"
                            variant="outline"
                            @click="mode = 'edit'"
                            >Edit profile</Button
                        >
                        <button
                            v-if="person.can.manageRoles"
                            type="button"
                            :class="[small, 'text-link']"
                            @click="mode = 'roles'"
                        >
                            Manage roles
                        </button>
                        <button
                            v-if="person.can.manageStatus"
                            type="button"
                            :class="[
                                small,
                                person.isActive
                                    ? 'text-destructive'
                                    : 'text-link',
                            ]"
                            @click="mode = 'status'"
                        >
                            {{ person.isActive ? 'Deactivate' : 'Activate' }}
                        </button>
                    </div>
                </section>
            </div>
        </template>
        <section
            v-else
            :class="card"
            class="p-3 sm:p-4"
            aria-label="HR requests"
        >
            <div
                v-for="r in requests"
                :key="r.id"
                class="grid min-h-16 items-center gap-3 border-b px-2 py-3 last:border-b-0 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_136px]"
            >
                <span class="min-w-0"
                    ><span class="block text-[14px] font-semibold">{{
                        r.name
                    }}</span
                    ><span
                        class="block text-[13px] [overflow-wrap:anywhere] text-muted-foreground"
                        >{{ r.email }}</span
                    ></span
                >
                <span class="min-w-0 text-[14px]"
                    ><span class="block">{{ r.line }}</span
                    ><span class="block text-[13px] text-muted-foreground"
                        >{{ r.requestedBy }}, {{ r.requestedOn }}</span
                    ></span
                >
                <Button
                    v-if="r.kind === 'account' || r.account"
                    variant="outline"
                    class="w-[136px]"
                    :aria-label="`${r.kind === 'account' ? 'Mark done' : 'Link account'}: ${r.name}`"
                    @click="handle(r)"
                    >{{
                        r.kind === 'account' ? 'Mark done' : 'Link account'
                    }}</Button
                >
                <span
                    v-else
                    class="text-[13px] font-medium text-muted-foreground"
                    >{{ r.waiting }}</span
                >
            </div>
        </section>

        <HrFormDialog
            v-if="person"
            :open="mode === 'view'"
            title="Staff details"
            :hero="hero"
            width="sm:max-w-[600px]"
            @update:open="(o) => !o && (mode = null)"
        >
            <StaffBody :person="person" @branch="branch" />
            <template
                v-if="person.can.manageRoles || person.can.manageStatus"
                #more
            >
                <button
                    v-if="person.can.manageRoles"
                    type="button"
                    @click="mode = 'roles'"
                >
                    Manage roles
                </button>
                <button
                    v-if="person.can.manageStatus"
                    type="button"
                    :class="person.isActive && 'text-destructive'"
                    @click="mode = 'status'"
                >
                    {{ person.isActive ? 'Deactivate' : 'Activate' }}
                </button>
            </template>
            <template #foot
                ><Button variant="outline" @click="mode = null">Close</Button
                ><Button v-if="person.can.update" @click="mode = 'edit'"
                    >Edit profile</Button
                ></template
            >
        </HrFormDialog>
        <StaffForm
            v-if="canCreate && options && mode === 'create'"
            mode="create"
            :options="options"
            :today="today"
            @close="back"
            @saved="saved"
        />
        <StaffForm
            v-if="
                person &&
                options &&
                (mode === 'edit' || mode === 'roles' || mode === 'branch')
            "
            :key="mode"
            :mode="mode"
            :person="person"
            :assignment="assignment"
            :options="options"
            :today="today"
            @close="back"
            @saved="saved"
        />
        <OperationalConfirmDialog
            v-if="person"
            :open="mode === 'status'"
            :title="
                person.isActive
                    ? 'Deactivate staff account?'
                    : 'Activate staff account?'
            "
            :description="
                person.isActive
                    ? 'They can no longer sign in. Their records stay.'
                    : 'They can sign in again.'
            "
            :hero="{
                label: 'Staff',
                value: person.name,
                detail: person.isActive ? 'Active' : 'Inactive',
            }"
            :confirm-label="person.isActive ? 'Deactivate' : 'Activate'"
            :destructive="person.isActive"
            :processing="status.processing"
            @update:open="(o) => !o && back()"
            @confirm="flip"
        />
        <OperationalConfirmDialog
            v-if="handled"
            :open="true"
            :title="
                handled.kind === 'account'
                    ? 'Mark this as done?'
                    : 'Link this account?'
            "
            :description="
                handled.kind === 'account'
                    ? 'Only after the staff account has been created.'
                    : `Account: ${handled.account?.name}`
            "
            :hero="{
                label: handled.line,
                value: handled.name,
                detail: handled.email,
            }"
            :processing="settling"
            :error="settleError"
            :confirm-label="
                handled.kind === 'account' ? 'Mark done' : 'Link account'
            "
            @update:open="(o) => !o && (handled = null)"
            @confirm="settle"
        />
    </PageFrame>
</template>
