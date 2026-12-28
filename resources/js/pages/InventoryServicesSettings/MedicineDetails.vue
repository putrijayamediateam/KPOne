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
import SettingsFrame from '@/components/settings/SettingsFrame.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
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
import { CompactPagination } from '@/components/ui/pagination';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState } from '@/components/ui/state';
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
// Settings rebuild (22 Dec 2026): Add opens as a pop-up, like Consultation settings.
const adding = ref(false);
const openAdd = () => {
    resetAdd();
    adding.value = true;
};
const save = () =>
    addForm.post(
        `/inventory-services-settings/medicine-details/${dialogType.value}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                resetAdd();
                adding.value = false;
            },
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
const statusChip = (option: Option) =>
    option.active
        ? {
              label: 'Active',
              tone: 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/15 dark:text-emerald-300',
          }
        : {
              label: 'Archived',
              tone: 'bg-black/[0.06] text-[#3a3a3c] dark:bg-white/10 dark:text-zinc-300',
          };
const inputClass =
    'mt-1.5 h-10 w-full rounded-[10px] border-0 !border-[1px] border-solid !border-[#c7c7cc] !bg-white px-3 text-[14px] font-normal shadow-none dark:!border-white/20 dark:!bg-card';
const closeClass =
    'grid size-[34px] shrink-0 place-items-center rounded-full bg-black/[0.06] text-[18px] dark:bg-white/10';
const labelError = (index: number) =>
    (addForm.errors as Record<string, string>)[`labels.${index}`];
</script>

<template>
    <Head title="Prescribing options" />
    <PageFrame width="default">
        <SettingsFrame current="options" />
        <section
            class="flex min-w-0 flex-col gap-4 rounded-[18px] bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5"
        >
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="text-[15px] font-bold">Prescribing options</h2>
                    <p class="mt-0.5 text-[12px] text-muted-foreground">
                        Set up your drug groups, dosage units and instructions.
                    </p>
                </div>
                <Button
                    class="min-h-11 shrink-0 lg:min-h-9"
                    data-testid="add-option"
                    @click="openAdd"
                    >Add new</Button
                >
            </div>
            <nav
                ref="tabStrip"
                aria-label="Prescribing Options tabs"
                class="flex max-w-full [scrollbar-width:none] gap-0.5 self-start overflow-x-auto rounded-full bg-muted p-[3px]"
                :class="
                    moreTabsRight
                        ? '[mask-image:linear-gradient(to_right,#000_calc(100%-2.5rem),transparent)] xl:[mask-image:none]'
                        : ''
                "
                data-testid="medicine-details-tabs"
                @scroll.passive="updateTabFade"
                @focusin="revealFocusedTab"
            >
                <SlidingPill />
                <Link
                    v-for="(label, type) in tabs"
                    :key="type"
                    :href="`/inventory-services-settings/medicine-details?type=${type}`"
                    :aria-current="props.type === type ? 'page' : undefined"
                    :class="[
                        'flex min-h-11 shrink-0 items-center gap-3 rounded-full px-4 text-[13px] font-medium capitalize lg:min-h-8',
                        props.type === type
                            ? 'bg-card font-semibold text-foreground shadow-card'
                            : 'text-muted-foreground',
                    ]"
                    ><span class="normal-case">{{ label }}</span
                    ><span
                        class="rounded-full bg-primary px-1.5 text-xs leading-[18px] font-semibold text-primary-foreground tabular-nums"
                        :data-testid="`tab-count-${type}`"
                        >{{ counts[type]?.active ?? 0 }}</span
                    ></Link
                >
            </nav>
            <p
                v-if="generalError"
                role="alert"
                class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
            >
                {{ generalError }}
            </p>
            <div class="min-w-0">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <h3 class="text-[14px] font-semibold">{{ title }}</h3>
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
                            <span
                                class="rounded-full px-2 py-0.5 text-[12px] font-semibold"
                                :class="statusChip(option).tone"
                                data-testid="status-word"
                                >{{ statusChip(option).label }}</span
                            >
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
                                    ><DropdownMenuItem
                                        v-else
                                        @select="toggle(option)"
                                        >Restore</DropdownMenuItem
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
                                    <td
                                        class="font-semibold [overflow-wrap:anywhere]"
                                    >
                                        {{ option.label }}
                                    </td>
                                    <td>
                                        <span
                                            class="inline-flex rounded-full px-2 py-0.5 text-[12px] font-semibold"
                                            :class="statusChip(option).tone"
                                            data-testid="status-word"
                                            >{{
                                                statusChip(option).label
                                            }}</span
                                        >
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
                                                ><DropdownMenuItem
                                                    v-else
                                                    @select="toggle(option)"
                                                    >Restore</DropdownMenuItem
                                                >
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </td>
                                </tr>
                            </template>
                        </OperationalTable>
                    </div>
                    <CompactPagination
                        v-if="pagination.lastPage > 1"
                        class="mt-4"
                        :current-page="pagination.currentPage"
                        :last-page="pagination.lastPage"
                        :total="pagination.total"
                        @change="go"
                    />
                </div>
            </div>
        </section>
        <Dialog :open="adding" @update:open="adding = $event">
            <DialogContent
                class="max-h-[92dvh] overflow-y-auto p-5 sm:max-w-[480px]"
                :show-close-button="false"
                data-testid="add-option-dialog"
            >
                <form class="grid gap-3" @submit.prevent="save">
                    <div class="flex items-start justify-between gap-2">
                        <DialogTitle as="h2" class="text-[19px] font-bold">
                            Add {{ title?.toLowerCase() }}
                        </DialogTitle>
                        <button
                            type="button"
                            :class="closeClass"
                            aria-label="Close"
                            @click="adding = false"
                        >
                            ×
                        </button>
                    </div>
                    <DialogDescription class="text-sm text-muted-foreground">
                        {{
                            batch
                                ? `You can add more than one ${title?.toLowerCase()} at one time`
                                : 'Add an option for future selections.'
                        }}
                    </DialogDescription>
                    <label
                        v-for="(_, index) in addForm.labels"
                        :key="index"
                        class="block text-[12px] font-semibold"
                        ><span>{{ title }} name</span
                        ><input
                            v-model="addForm.labels[index]"
                            required
                            maxlength="200"
                            :placeholder="`Enter ${title?.toLowerCase()} name`"
                            class="mt-1.5"
                            :class="inputClass" /><InputError
                            :message="labelError(index)"
                    /></label>
                    <InputError :message="addForm.errors.labels" /><InputError
                        :message="generalError"
                    /><Button
                        v-if="batch"
                        type="button"
                        variant="outline"
                        class="w-fit"
                        :disabled="
                            addForm.labels.length >= 20 || addForm.processing
                        "
                        @click="addForm.labels.push('')"
                        >Add more {{ title?.toLowerCase() }}</Button
                    >
                    <p class="text-xs text-muted-foreground">
                        A name that already exists, active or archived, is
                        refused.
                    </p>
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="addForm.processing"
                            @click="adding = false"
                            >Cancel</Button
                        ><Button type="submit" :disabled="addForm.processing"
                            >Add new</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>
        <OperationalConfirmDialog
            :open="archiving !== null"
            :title="`Archive this ${title?.toLowerCase() ?? 'option'}?`"
            description="It will be hidden from the picker for new prescriptions. Nothing is deleted, and you can restore it."
            :hero="{
                label: title ?? 'Option',
                value: archiving?.label,
                detail: 'Now in the picker',
            }"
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
    <Dialog v-model:open="renaming">
        <DialogContent
            class="p-5 sm:max-w-[480px]"
            :show-close-button="false"
            data-testid="rename-option-dialog"
        >
            <div class="flex items-start justify-between gap-2">
                <DialogTitle as="h2" class="text-[19px] font-bold"
                    >Rename {{ title?.toLowerCase() }}</DialogTitle
                >
                <button
                    type="button"
                    :class="closeClass"
                    aria-label="Close"
                    @click="renaming = false"
                >
                    ×
                </button>
            </div>
            <DialogDescription class="text-sm text-muted-foreground"
                >Changes future selections only. Saved medicines and
                prescriptions keep their text.</DialogDescription
            >
            <form class="grid gap-4" @submit.prevent="rename">
                <label class="block text-[12px] font-semibold"
                    ><span>{{ title }} name</span
                    ><input
                        v-model="renameForm.label"
                        required
                        maxlength="200"
                        class="mt-1.5"
                        :class="inputClass" /></label
                ><InputError :message="renameForm.errors.label" /><InputError
                    :message="generalError"
                />
                <div class="flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="renameForm.processing"
                        @click="renaming = false"
                        >Cancel</Button
                    ><Button type="submit" :disabled="renameForm.processing"
                        >Save</Button
                    >
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
