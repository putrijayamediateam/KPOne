<script lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';

// Kept between the two Staff files pages, so choosing a person never loses what was typed or how far the list was scrolled.
const list = reactive({
    q: '',
    show: 'all',
    branch: '',
    type: '',
    status: '',
    scroll: 0,
});
</script>

<script setup lang="ts">
// Staff files (owner, HR prototype): the people on the left, everything about the chosen one on the right. On a phone the
// list and the file are two screens.
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import type {
    RecordOptions,
    StaffFilesList,
} from '@/components/hr/records/types';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import { dots, HR_CARD, HR_LINK } from '@/lib/hr-ui';

const props = defineProps<{
    files: StaffFilesList;
    options: RecordOptions;
    canManage: boolean;
    /** The person on the right, if any. */
    current: string | null;
    /** The list is the page: on a phone the file stays away until someone is chosen. */
    index?: boolean;
}>();

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);

// ---- The list: everything narrows in the browser, over the people already loaded ----
const pills = computed(() => {
    const rows = props.files.rows;

    return [
        { value: 'all', label: 'All' },
        {
            value: 'attention',
            label: 'Needs attention',
            count: rows.filter((r) => r.attention.length).length,
            due: true,
        },
        { value: 'locums', label: 'Locums' },
    ];
});
const shown = computed(() => {
    const q = list.q.trim().toLowerCase();

    return props.files.rows.filter(
        (r) =>
            (q === '' || r.name.toLowerCase().includes(q)) &&
            (list.show === 'all' ||
                (list.show === 'attention'
                    ? r.attention.length > 0
                    : r.kind === 'locum')) &&
            (list.branch === '' || String(r.branchId) === list.branch) &&
            (list.type === '' || r.type === list.type) &&
            (list.status === '' || r.status === list.status),
    );
});
const filterCount = computed(
    () => [list.branch, list.type, list.status].filter(Boolean).length,
);
const filtering = ref(false);
const statusOptions = [
    { value: '', label: 'Any status' },
    { value: 'active', label: 'Active' },
    { value: 'probation', label: 'On probation' },
    { value: 'ended', label: 'Left' },
    { value: 'none', label: 'No employment period' },
];
const clearFilters = () => {
    Object.assign(list, { branch: '', type: '', status: '', q: '' });
    filtering.value = false;

    // An old link may still carry a filter to the server.
    if (Object.values(props.files.filters).some(Boolean)) {
        router.get('/hr/records', { tab: 'files' });
    }
};
const people = ref<HTMLElement | null>(null);
onMounted(() => {
    const box = people.value;

    if (!box) {
        return;
    }

    box.scrollTop = list.scroll;
    // Someone opened from another page may be further down the list.
    const row = box.querySelector<HTMLElement>('[aria-current]');

    if (row) {
        const [b, r] = [box, row].map((el) => el.getBoundingClientRect());

        if (r.top < b.top || r.bottom > b.bottom) {
            // A whole row at the top, two people above the chosen one.
            const li = row.parentElement;
            const top =
                li?.previousElementSibling?.previousElementSibling ?? li;
            box.scrollTop += (top ?? row).getBoundingClientRect().top - b.top;
        }
    }
});

// ---- Open a staff file, add a locum ----
const openFile = reactive({
    open: false,
    userId: '',
    key: '',
    processing: false,
});
const startOpenFile = () =>
    Object.assign(openFile, {
        open: true,
        userId: '',
        key: crypto.randomUUID(),
    });
const sendOpenFile = () => {
    openFile.processing = true;
    router.post(
        '/hr/records/files',
        { user_id: openFile.userId, idempotency_key: openFile.key },
        {
            preserveState: 'errors',
            onFinish: () => (openFile.processing = false),
        },
    );
};
const openFileName = computed(
    () =>
        props.files.withoutFile.find((u) => String(u.id) === openFile.userId)
            ?.name ?? 'Choose a staff member',
);
const locum = reactive({
    open: false,
    name: '',
    phone: '',
    key: '',
    processing: false,
});
const startLocum = () =>
    Object.assign(locum, {
        open: true,
        name: '',
        phone: '',
        key: crypto.randomUUID(),
    });
const sendLocum = () => {
    locum.processing = true;
    router.post(
        '/hr/records/locums',
        {
            display_name: locum.name,
            phone: locum.phone,
            idempotency_key: locum.key,
        },
        {
            preserveState: 'errors',
            onFinish: () => (locum.processing = false),
        },
    );
};
const HEAD = 'h-11 rounded-full px-4 text-[13.5px] font-semibold lg:h-9';
</script>

<template>
    <header
        class="flex min-w-0 flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7"
        :class="{ 'max-lg:hidden': !index }"
    >
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="grid gap-2">
                <h1
                    class="text-[26px] leading-tight font-bold tracking-[-0.02em]"
                >
                    Staff files
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    Pick a person. Everything about them is in their file.
                </p>
            </div>
            <div v-if="canManage" class="flex flex-wrap gap-2">
                <Button
                    variant="outline"
                    :class="HEAD"
                    data-test="add-locum"
                    @click="startLocum"
                    >Add a locum</Button
                >
                <Button
                    :class="HEAD"
                    data-test="open-file"
                    @click="startOpenFile"
                    >Open a staff file</Button
                >
            </div>
        </div>
        <HrHubTabs hub="people" current="records" />
        <SyntheticNote />
    </header>
    <div
        class="grid w-full min-w-0 flex-1 gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5 lg:grid-cols-[300px_minmax(0,1fr)] lg:items-start lg:px-7"
        data-test="staff-files"
    >
        <aside
            :class="[HR_CARD, { 'max-lg:hidden': !index }]"
            class="flex min-w-0 flex-col gap-2.5 p-3 lg:sticky lg:top-4 lg:max-h-[calc(100svh-6rem)]"
            aria-label="People"
            data-test="files-list-pane"
        >
            <div class="flex shrink-0 items-center gap-2">
                <Input
                    v-model="list.q"
                    type="search"
                    placeholder="Search by name"
                    aria-label="Search by name"
                    autocomplete="off"
                    class="min-w-0 flex-1"
                />
                <Button
                    variant="outline"
                    class="h-11 rounded-full px-3.5 text-[13px] font-semibold lg:h-9"
                    data-test="files-filter"
                    @click="filtering = true"
                    >{{
                        filterCount ? `Filters · ${filterCount}` : 'Filters'
                    }}</Button
                >
            </div>
            <!-- One row that fills the card: only the count that asks for work is shown. -->
            <PolicyTabs
                class="!flex !w-full shrink-0 !flex-nowrap [&>button]:grow [&>button]:justify-center [&>button]:px-2"
                v-model="list.show"
                :options="pills"
                label="Show staff"
                remember="hr-staff-files-show"
            />
            <EmptyState
                v-if="files.total === 0"
                title="No staff files yet."
                description="Open a staff file for someone with a KPJaya account, or add a locum."
            />
            <div
                v-else-if="!shown.length"
                class="px-2 py-4 text-[13px] text-muted-foreground"
            >
                No staff files match.
                <button
                    type="button"
                    :class="HR_LINK.blue"
                    @click="
                        list.show = 'all';
                        clearFilters();
                    "
                >
                    Show everyone
                </button>
            </div>
            <ul
                v-else
                ref="people"
                class="-mx-1 flex min-h-0 flex-col gap-0.5 px-1 lg:overflow-y-auto"
                aria-label="Staff files"
                @scroll="list.scroll = ($event.target as HTMLElement).scrollTop"
            >
                <li v-for="row in shown" :key="row.id">
                    <Link
                        :href="`/hr/records/${row.id}`"
                        preserve-scroll
                        class="block rounded-[12px] py-2 pr-2.5 pl-4 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="
                            row.id === current
                                ? [
                                      'row-chosen',
                                      index &&
                                          'max-lg:!bg-transparent max-lg:before:hidden',
                                  ]
                                : 'hover:bg-muted/60'
                        "
                        :aria-current="row.id === current ? 'page' : undefined"
                        data-test="file-row"
                    >
                        <span class="flex items-center gap-2">
                            <span class="truncate font-semibold">{{
                                row.name
                            }}</span>
                            <span
                                v-if="row.attention.length"
                                class="size-2 shrink-0 rounded-full bg-[#d08700]"
                                aria-hidden="true"
                            ></span>
                            <span v-if="row.attention.length" class="sr-only"
                                >, needs attention:
                                {{ row.attention.join(', ') }}</span
                            >
                        </span>
                        <span
                            class="block truncate text-[12.5px] text-muted-foreground"
                            >{{
                                dots(
                                    row.role,
                                    row.branch,
                                    row.status === 'active'
                                        ? null
                                        : row.statusLabel,
                                )
                            }}</span
                        >
                    </Link>
                </li>
            </ul>
        </aside>
        <div
            class="flex min-w-0 flex-col gap-4"
            :class="{ 'max-lg:hidden': index }"
        >
            <slot />
        </div>
    </div>

    <HrFormDialog
        v-model:open="filtering"
        title="Filter staff files"
        :hero="{
            label: 'Staff files',
            value: `${shown.length} of ${files.rows.length} people`,
        }"
        width="sm:max-w-[480px]"
        data-test="files-filter-form"
    >
        <div class="grid gap-3">
            <div class="grid min-w-0 gap-1.5">
                <Label for="files-branch">Branch</Label>
                <OperationalSelect
                    trigger-class="max-lg:h-11"
                    id="files-branch"
                    v-model="list.branch"
                    label="Branch"
                    :options="[
                        { value: '', label: 'All branches' },
                        ...files.branches.map((b) => ({
                            value: String(b.id),
                            label: b.name,
                        })),
                    ]"
                />
            </div>
            <div class="grid min-w-0 gap-1.5">
                <Label for="files-type">Type</Label>
                <OperationalSelect
                    trigger-class="max-lg:h-11"
                    id="files-type"
                    v-model="list.type"
                    label="Type"
                    :options="[
                        { value: '', label: 'All types' },
                        ...options.types,
                    ]"
                />
            </div>
            <div class="grid min-w-0 gap-1.5">
                <Label for="files-status">Status</Label>
                <OperationalSelect
                    trigger-class="max-lg:h-11"
                    id="files-status"
                    v-model="list.status"
                    label="Status"
                    :options="statusOptions"
                />
            </div>
        </div>
        <template #foot>
            <Button type="button" variant="secondary" @click="clearFilters"
                >Clear</Button
            >
            <Button type="button" @click="filtering = false">Done</Button>
        </template>
    </HrFormDialog>

    <HrFormDialog
        v-model:open="openFile.open"
        title="Open a staff file"
        :hero="{
            label: 'For someone with a KPJaya account',
            value: openFileName,
            detail: 'HR never changes the account',
        }"
        width="sm:max-w-[480px]"
        data-test="open-file-sheet"
    >
        <form id="open-file-form" @submit.prevent="sendOpenFile">
            <p
                v-if="!files.withoutFile.length"
                class="text-sm text-muted-foreground"
            >
                Everyone with a KPJaya account already has a staff file.
            </p>
            <div v-else class="grid gap-1.5">
                <Label for="open-file-user">Staff member</Label>
                <OperationalSelect
                    trigger-class="max-lg:h-11"
                    id="open-file-user"
                    v-model="openFile.userId"
                    label="Staff member"
                    placeholder="Choose a staff member"
                    :options="
                        files.withoutFile.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))
                    "
                    :invalid="!!errors.user_id"
                />
                <InputError :message="errors.user_id" />
            </div>
        </form>
        <template #foot>
            <Button
                type="button"
                variant="secondary"
                @click="openFile.open = false"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="open-file-form"
                :disabled="openFile.processing || !files.withoutFile.length"
                >{{
                    openFile.processing ? 'Opening…' : 'Open staff file'
                }}</Button
            >
        </template>
    </HrFormDialog>

    <HrFormDialog
        v-model:open="locum.open"
        title="Add a locum"
        :hero="{
            label: 'Staff file only',
            value: locum.name.trim() || 'New locum',
            detail: 'No KPJaya sign-in until HR asks for one',
        }"
        width="sm:max-w-[480px]"
        data-test="locum-sheet"
    >
        <form id="locum-form" class="grid gap-3" @submit.prevent="sendLocum">
            <div class="grid gap-1.5">
                <Label for="locum-name">Name</Label>
                <Input
                    id="locum-name"
                    v-model="locum.name"
                    class="max-lg:h-11"
                    :aria-invalid="!!errors.display_name"
                />
                <InputError :message="errors.display_name" />
            </div>
            <div class="grid gap-1.5">
                <Label for="locum-phone">Contact phone (optional)</Label>
                <Input
                    id="locum-phone"
                    v-model="locum.phone"
                    type="tel"
                    class="max-lg:h-11"
                    :aria-invalid="!!errors.phone"
                />
                <InputError :message="errors.phone" />
            </div>
        </form>
        <template #foot>
            <Button
                type="button"
                variant="secondary"
                @click="locum.open = false"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="locum-form"
                :disabled="locum.processing"
                data-test="locum-save"
                >{{ locum.processing ? 'Adding…' : 'Add locum' }}</Button
            >
        </template>
    </HrFormDialog>
</template>
