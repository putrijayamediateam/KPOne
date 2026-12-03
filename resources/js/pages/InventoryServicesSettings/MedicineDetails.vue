<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Ellipsis } from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { EmptyState } from '@/components/ui/state';
import { Switch } from '@/components/ui/switch';
import { OperationalTable } from '@/components/ui/table';

type Option = {
    id: number;
    label: string;
    active: boolean;
    lockVersion: number;
};
const props = defineProps<{
    branchId: number;
    type: string;
    tabs: Record<string, string>;
    q: string;
    counts: Record<string, { active: number; archived: number }>;
    options: Option[];
    pagination: { currentPage: number; lastPage: number; total: number };
}>();
const page = usePage();
const search = ref(props.q);
const searching = ref(Boolean(props.q));
watch(
    () => props.q,
    (value) => {
        search.value = value;
    },
);
const renaming = ref(false);
const selected = ref<Option | null>(null);
const batch = computed(() => ['precaution', 'indication'].includes(props.type));
const title = computed(() => props.tabs[props.type]);
// "Drug group" -> "drug groups", "Frequency" -> "frequencies": used in the empty state and the search name.
const plural = computed(() => {
    const label = (title.value ?? 'option').toLowerCase();

    return label.endsWith('y') ? `${label.slice(0, -1)}ies` : `${label}s`;
});
const emptyTitle = computed(() =>
    props.q
        ? `No ${plural.value} match "${props.q}"`
        : `No ${plural.value} yet`,
);
const emptyDescription = computed(() =>
    props.q ? 'Try another search.' : 'Add one with Add new.',
);
// DD-30 pattern (Daniel, CAT-5): on a phone the tab strip scrolls, so fade its right edge while more tabs are hidden
// and bring the current or focused tab into view.
const tabStrip = ref<HTMLElement | null>(null);
const moreTabsRight = ref(false);
const updateTabFade = () => {
    const nav = tabStrip.value;

    moreTabsRight.value =
        nav !== null &&
        nav.scrollWidth > nav.clientWidth + 1 &&
        nav.scrollLeft + nav.clientWidth < nav.scrollWidth - 1;
};
const revealTab = (tab: HTMLElement | null | undefined) => {
    const nav = tabStrip.value;

    if (!nav || !tab) {
        return;
    }

    const navBox = nav.getBoundingClientRect();
    const tabBox = tab.getBoundingClientRect();

    if (tabBox.left < navBox.left) {
        nav.scrollLeft -= navBox.left - tabBox.left;
    } else if (tabBox.right > navBox.right) {
        nav.scrollLeft += tabBox.right - navBox.right;
    }

    updateTabFade();
};
const revealFocusedTab = (event: FocusEvent) =>
    revealTab(event.target as HTMLElement | null);
let tabResizeObserver: ResizeObserver | undefined;
onMounted(() => {
    void nextTick(() => {
        revealTab(
            tabStrip.value?.querySelector<HTMLElement>('[aria-current="page"]'),
        );
        updateTabFade();
    });

    if (typeof ResizeObserver !== 'undefined' && tabStrip.value) {
        tabResizeObserver = new ResizeObserver(updateTabFade);
        tabResizeObserver.observe(tabStrip.value);
    }
});
onBeforeUnmount(() => tabResizeObserver?.disconnect());
const dialogType = ref(props.type);
const addForm = useForm({
    expected_branch_id: props.branchId,
    idempotency_key: crypto.randomUUID(),
    labels: [''],
});
const renameForm = useForm({
    expected_branch_id: props.branchId,
    idempotency_key: crypto.randomUUID(),
    lock_version: 1,
    label: '',
});
const busy = ref<number | null>(null);
const statusKeys = new Map<string, string>();
const generalError = computed(
    () =>
        page.props.errors?.option ||
        page.props.errors?.expected_branch_id ||
        page.props.errors?.idempotency_key,
);
const go = (number = 1) =>
    router.get(
        '/inventory-services-settings/medicine-details',
        {
            type: props.type,
            q: search.value || undefined,
            page: number > 1 ? number : undefined,
        },
        { preserveScroll: true, preserveState: true },
    );
// The Add panel is always on the page (Clean Look): start a fresh form with a new retry key.
const resetAdd = () => {
    addForm.reset();
    addForm.clearErrors();
    addForm.expected_branch_id = props.branchId;
    addForm.idempotency_key = crypto.randomUUID();
    dialogType.value = props.type;
};
watch(
    () => props.type,
    () => resetAdd(),
);
const tabCounts = computed(
    () => props.counts[props.type] ?? { active: 0, archived: 0 },
);
// Below the xl width the Add panel sits under the list: the header button brings it into view.
const addPanel = ref<HTMLElement | null>(null);
const openAdd = () => {
    addPanel.value?.scrollIntoView({ block: 'start', behavior: 'smooth' });
    addPanel.value?.querySelector<HTMLInputElement>('input')?.focus({
        preventScroll: true,
    });
};
const save = () =>
    addForm.post(
        `/inventory-services-settings/medicine-details/${dialogType.value}`,
        {
            preserveScroll: true,
            onSuccess: () => resetAdd(),
        },
    );
const openRename = (option: Option) => {
    selected.value = option;
    dialogType.value = props.type;
    renameForm.clearErrors();
    renameForm.label = option.label;
    renameForm.lock_version = option.lockVersion;
    renameForm.expected_branch_id = props.branchId;
    renameForm.idempotency_key = crypto.randomUUID();
    renaming.value = true;
};
const rename = () => {
    if (!selected.value) {
        return;
    }

    renameForm.patch(
        `/inventory-services-settings/medicine-details/${dialogType.value}/${selected.value.id}/rename`,
        {
            preserveScroll: true,
            onSuccess: () => {
                renaming.value = false;
            },
        },
    );
};
const applyToggle = (option: Option) => {
    if (busy.value !== null) {
        return;
    }

    busy.value = option.id;
    const token = `${option.id}:${option.lockVersion}:${!option.active}`;
    const key = statusKeys.get(token) ?? crypto.randomUUID();
    statusKeys.set(token, key);
    router.patch(
        `/inventory-services-settings/medicine-details/${props.type}/${option.id}/active`,
        {
            expected_branch_id: props.branchId,
            lock_version: option.lockVersion,
            active: !option.active,
            idempotency_key: key,
        },
        {
            preserveScroll: true,
            onSuccess: () => statusKeys.delete(token),
            onFinish: () => {
                busy.value = null;
            },
        },
    );
};
// Owner decision 2026-11-29: archiving asks first (same pattern as Payment methods); restoring does not.
const archiving = ref<Option | null>(null);
const toggle = (option: Option) => {
    if (option.active) {
        archiving.value = option;

        return;
    }

    applyToggle(option);
};
const confirmArchive = () => {
    const option = archiving.value;
    archiving.value = null;

    if (option) {
        applyToggle(option);
    }
};
const labelError = (index: number) =>
    (addForm.errors as Record<string, string>)[`labels.${index}`];
</script>

<template>
    <Head title="Prescribing Options — Inventory and services settings" />
    <PageFrame>
        <nav
            aria-label="Inventory and services settings"
            class="inline-flex max-w-full [scrollbar-width:none] items-center gap-0.5 self-start overflow-x-auto rounded-full bg-muted p-[3px] [&>*]:shrink-0 [&>*]:whitespace-nowrap"
        >
            <span
                aria-current="page"
                class="flex min-h-11 items-center rounded-full bg-card px-4 text-[13px] font-semibold text-foreground shadow-card lg:min-h-8"
                >Prescribing Options</span
            >
            <Link
                href="/inventory-services-settings/suppliers"
                class="flex min-h-11 items-center rounded-full px-4 text-[13px] font-medium text-foreground hover:bg-card/60 lg:min-h-8"
                >Suppliers</Link
            >
        </nav>
        <section class="min-w-0">
            <p class="mb-3 text-[13px] text-muted-foreground">
                Clinic Management <span class="mx-2">/</span> Inventory and
                services settings
            </p>
            <PageHeader title="Inventory and services settings" />
            <div class="mt-5">
                <h2 class="text-lg font-medium">Prescribing Options</h2>
                <p class="text-sm text-muted-foreground">
                    Set up your drug groups, dosage units and instructions.
                </p>
            </div>
            <p
                v-if="generalError"
                role="alert"
                class="mt-4 rounded border border-destructive p-3 text-sm text-destructive"
            >
                {{ generalError }}
            </p>
            <div
                class="mt-6 grid min-w-0 gap-4 xl:grid-cols-[240px_minmax(0,1fr)_320px] xl:items-start"
            >
                <nav
                    ref="tabStrip"
                    aria-label="Prescribing Options tabs"
                    class="flex max-w-full overflow-x-auto border-b xl:flex-col xl:overflow-visible xl:rounded-xl xl:border xl:bg-card xl:p-3 xl:shadow-card"
                    :class="
                        moreTabsRight
                            ? '[mask-image:linear-gradient(to_right,#000_calc(100%-2.5rem),transparent)] xl:[mask-image:none]'
                            : ''
                    "
                    data-testid="medicine-details-tabs"
                    @scroll.passive="updateTabFade"
                    @focusin="revealFocusedTab"
                >
                    <Link
                        v-for="(label, type) in tabs"
                        :key="type"
                        :href="`/inventory-services-settings/medicine-details?type=${type}`"
                        :aria-current="props.type === type ? 'page' : undefined"
                        :class="[
                            'flex min-h-11 shrink-0 items-center gap-3 border-b-2 px-5 py-3 text-sm font-medium xl:justify-between xl:rounded-lg xl:border-b-0 xl:px-3 xl:py-2',
                            props.type === type
                                ? 'border-foreground xl:bg-accent xl:shadow-[inset_3px_0_0_0_var(--accent-blue)]'
                                : 'border-transparent text-muted-foreground xl:text-foreground',
                        ]"
                        ><span>{{ label }}</span
                        ><span
                            class="text-xs font-normal text-muted-foreground"
                            :data-testid="`tab-count-${type}`"
                            >{{ counts[type]?.active ?? 0 }}</span
                        ></Link
                    >
                </nav>
                <div
                    class="min-w-0 md:rounded-xl md:border md:bg-card md:p-4 md:shadow-card"
                >
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <h3 class="text-base font-semibold">{{ title }}</h3>
                        <span
                            class="text-[12.5px] text-muted-foreground"
                            data-testid="tab-summary"
                            >{{ tabCounts.active }} active ·
                            {{ tabCounts.archived }} archived</span
                        >
                        <div class="ml-auto flex max-w-full items-center gap-2">
                            <form
                                v-if="searching"
                                class="flex min-w-0 items-center gap-2"
                                @submit.prevent="go()"
                            >
                                <label
                                    for="option-search"
                                    class="text-xs font-medium md:sr-only"
                                    >Search {{ plural }}</label
                                ><input
                                    id="option-search"
                                    v-model="search"
                                    type="search"
                                    maxlength="200"
                                    :placeholder="`Search ${plural}`"
                                    class="h-9 min-w-0 rounded-md border bg-background px-3 text-sm"
                                /><Button
                                    type="submit"
                                    variant="ghost"
                                    size="sm"
                                    :aria-label="`Search ${plural}`"
                                    class="min-h-11 min-w-11 md:min-h-8 md:min-w-8"
                                    ><svg
                                        viewBox="0 0 24 24"
                                        class="size-5"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="2"
                                        aria-hidden="true"
                                    >
                                        <circle cx="10.5" cy="10.5" r="6.5" />
                                        <path d="m16 16 4 4" /></svg
                                ></Button>
                            </form>
                            <Button
                                v-else
                                variant="ghost"
                                size="sm"
                                :aria-label="`Search ${plural}`"
                                class="min-h-11 min-w-11 md:min-h-8 md:min-w-8"
                                @click="searching = true"
                                ><svg
                                    viewBox="0 0 24 24"
                                    class="size-5"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    aria-hidden="true"
                                >
                                    <circle cx="10.5" cy="10.5" r="6.5" />
                                    <path d="m16 16 4 4" /></svg
                            ></Button>
                            <Button
                                size="sm"
                                variant="outline"
                                class="xl:hidden"
                                @click="openAdd"
                                >Add new</Button
                            >
                        </div>
                    </div>

                    <section
                        class="mt-4 grid grid-cols-1 gap-3 md:hidden"
                        aria-label="Prescribing Options options"
                        data-testid="settings-cards"
                    >
                        <EmptyState
                            v-if="options.length === 0"
                            :title="emptyTitle"
                            :description="emptyDescription"
                        />
                        <article
                            v-for="option in options"
                            :key="option.id"
                            class="flex min-w-0 items-center gap-2 rounded-xl border bg-card py-1 pr-1 pl-4"
                            data-testid="settings-card"
                        >
                            <p
                                class="min-w-0 flex-1 text-sm font-medium [overflow-wrap:anywhere]"
                            >
                                {{ option.label }}
                            </p>
                            <Switch
                                :model-value="option.active"
                                :label="`${option.active ? 'Archive' : 'Restore'} ${option.label}`"
                                on-word="Active"
                                off-word="Archived"
                                :disabled="busy !== null"
                                @update:model-value="toggle(option)"
                            />
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="min-h-11 min-w-11 shrink-0"
                                        :aria-label="`More actions for ${option.label}`"
                                        :disabled="busy !== null"
                                        data-action="row-menu"
                                    >
                                        <Ellipsis
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem
                                        @select="openRename(option)"
                                        >Rename</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        v-if="option.active"
                                        @select="toggle(option)"
                                        >Archive</DropdownMenuItem
                                    >
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </article>
                    </section>
                    <div class="mt-4 hidden min-w-0 md:block">
                        <OperationalTable
                            label="Prescribing Options options"
                            class="[&_table]:table-fixed"
                            :columns="3"
                            :empty="options.length === 0"
                            :empty-message="`${emptyTitle}. ${emptyDescription}`"
                            min-width="0"
                        >
                            <template #head>
                                <tr>
                                    <th>Name</th>
                                    <th class="w-44">Status</th>
                                    <th class="w-24 text-right">Actions</th>
                                </tr>
                            </template>
                            <template #body>
                                <tr v-for="option in options" :key="option.id">
                                    <td class="[overflow-wrap:anywhere]">
                                        {{ option.label }}
                                    </td>
                                    <td>
                                        <div class="flex items-center gap-3">
                                            <Switch
                                                :model-value="option.active"
                                                :label="`${option.active ? 'Archive' : 'Restore'} ${option.label}`"
                                                on-word="Active"
                                                off-word="Archived"
                                                :disabled="busy !== null"
                                                @update:model-value="
                                                    toggle(option)
                                                "
                                            />
                                        </div>
                                    </td>
                                    <td class="text-right">
                                        <DropdownMenu>
                                            <DropdownMenuTrigger as-child>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    class="size-9"
                                                    :aria-label="`More actions for ${option.label}`"
                                                    :disabled="busy !== null"
                                                    data-action="row-menu"
                                                >
                                                    <Ellipsis
                                                        class="size-4"
                                                        aria-hidden="true"
                                                    />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem
                                                    @select="openRename(option)"
                                                    >Rename</DropdownMenuItem
                                                >
                                                <DropdownMenuItem
                                                    v-if="option.active"
                                                    @select="toggle(option)"
                                                    >Archive</DropdownMenuItem
                                                >
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </td>
                                </tr>
                            </template>
                        </OperationalTable>
                    </div>
                    <CompactPagination
                        class="mt-4"
                        :current-page="pagination.currentPage"
                        :last-page="pagination.lastPage"
                        :total="pagination.total"
                        @change="go"
                    />
                </div>
                <aside
                    id="add-option-panel"
                    ref="addPanel"
                    aria-label="Add new"
                    class="grid min-w-0 scroll-mt-20 gap-4"
                >
                    <form
                        class="grid gap-3 rounded-xl border bg-card p-4 shadow-card"
                        @submit.prevent="save"
                    >
                        <h2 class="text-base font-semibold">
                            Add {{ title?.toLowerCase() }}
                        </h2>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{
                                batch
                                    ? `You can add more than one ${title?.toLowerCase()} at one time`
                                    : 'Add an option for future selections.'
                            }}
                        </p>
                        <label
                            v-for="(_, index) in addForm.labels"
                            :key="index"
                            class="grid gap-2 text-sm"
                            >{{ title }} name<input
                                v-model="addForm.labels[index]"
                                required
                                maxlength="200"
                                :placeholder="`Enter ${title?.toLowerCase()} name`"
                                class="h-11 rounded-md border bg-background px-3" /><InputError
                                :message="labelError(index)"
                        /></label>
                        <InputError
                            :message="addForm.errors.labels"
                        /><InputError :message="generalError" /><Button
                            v-if="batch"
                            type="button"
                            variant="outline"
                            class="w-fit"
                            :disabled="
                                addForm.labels.length >= 20 ||
                                addForm.processing
                            "
                            @click="addForm.labels.push('')"
                            >Add more {{ title?.toLowerCase() }}</Button
                        >
                        <p class="text-xs text-muted-foreground">
                            A name that already exists, active or archived, is
                            refused.
                        </p>
                        <Button type="submit" :disabled="addForm.processing"
                            >Add new</Button
                        >
                    </form>
                    <section
                        class="grid gap-2 rounded-xl border bg-card p-4 shadow-card"
                    >
                        <h2 class="text-[15px] font-semibold">Good to know</h2>
                        <p class="rounded-xl bg-card-quiet p-3 text-[13px]">
                            Renaming changes the picker for new prescriptions.
                            Medicines already saved keep the words they were
                            saved with.
                        </p>
                        <p class="rounded-xl bg-card-quiet p-3 text-[13px]">
                            Archive hides an option from the picker. Nothing is
                            deleted, and you can restore it.
                        </p>
                    </section>
                </aside>
            </div>
        </section>
        <OperationalConfirmDialog
            :open="archiving !== null"
            :title="`Archive this ${title?.toLowerCase() ?? 'option'}?`"
            :description="`${archiving?.label ?? ''} will be hidden from the picker for new prescriptions. Nothing is deleted, and you can restore it.`"
            confirm-label="Archive"
            destructive
            @update:open="
                (value) => {
                    if (!value) archiving = null;
                }
            "
            @confirm="confirmArchive"
        />
    </PageFrame>
    <Dialog v-model:open="renaming"
        ><DialogContent class="sm:max-w-lg"
            ><DialogHeader
                ><DialogTitle>Rename {{ title?.toLowerCase() }}</DialogTitle
                ><DialogDescription
                    >Changes future selections only. Saved medicines and
                    prescriptions keep their text.</DialogDescription
                ></DialogHeader
            >
            <form class="grid gap-4" @submit.prevent="rename">
                <label class="grid gap-2 text-sm"
                    >{{ title }} name<input
                        v-model="renameForm.label"
                        required
                        maxlength="200"
                        class="h-11 rounded-md border bg-background px-3" /></label
                ><InputError :message="renameForm.errors.label" /><InputError
                    :message="generalError"
                /><DialogFooter
                    ><Button
                        type="button"
                        variant="ghost"
                        :disabled="renameForm.processing"
                        @click="renaming = false"
                        >Cancel</Button
                    ><Button type="submit" :disabled="renameForm.processing"
                        >Save</Button
                    ></DialogFooter
                >
            </form></DialogContent
        ></Dialog
    >
</template>
