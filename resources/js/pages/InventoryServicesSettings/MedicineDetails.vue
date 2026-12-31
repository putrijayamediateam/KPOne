<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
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
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { CompactPagination } from '@/components/ui/pagination';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';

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
watch(
    () => props.q,
    (value) => {
        search.value = value;
    },
);
const renaming = ref(false);
const renamingName = ref('');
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
    renamingName.value = option.label;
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
const inputClass =
    'mt-1.5 h-10 w-full rounded-[10px] border-0 !border-[1px] border-solid !border-[#c7c7cc] !bg-white px-3 text-[14px] font-normal shadow-none dark:!border-white/20 dark:!bg-card';
const labelError = (index: number) =>
    (addForm.errors as Record<string, string>)[`labels.${index}`];
</script>

<template>
    <Head title="Prescribing options" />
    <PageFrame width="default">
        <SettingsFrame current="options" />
        <Teleport defer to="#settings-actions"
            ><Button data-testid="add-option" @click="openAdd"
                >Add {{ title?.toLowerCase() }}</Button
            ></Teleport
        >
        <div class="flex min-w-0 flex-col gap-4">
            <p
                v-if="generalError"
                role="alert"
                class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
            >
                {{ generalError }}
            </p>
            <div class="flex flex-wrap items-center gap-3">
                <OperationalTabs
                    :model-value="type"
                    :tabs="
                        Object.entries(tabs).map(([value, label]) => ({
                            value,
                            label,
                            count: counts[value]?.active ?? 0,
                        }))
                    "
                    label="Prescribing options"
                    variant="pill"
                    class="w-fit max-w-full"
                    data-testid="medicine-details-tabs"
                    @update:model-value="
                        (v) =>
                            router.get(
                                '/inventory-services-settings/medicine-details',
                                { type: v },
                            )
                    "
                />
                <form
                    class="relative w-full min-w-0 sm:ml-auto sm:w-72"
                    role="search"
                    @submit.prevent="go()"
                >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    /><input
                        id="option-search"
                        v-model="search"
                        type="search"
                        maxlength="200"
                        :aria-label="`Search ${plural}`"
                        :placeholder="`Search ${plural}`"
                        class="h-11 w-full rounded-[10px] border border-input bg-card pr-3 pl-9 text-[14px] outline-none focus:border-ring focus:ring-2 focus:ring-ring/20 lg:h-10"
                    />
                </form>
            </div>
            <section
                class="min-w-0 rounded-2xl bg-card p-3 shadow-card sm:p-4 dark:ring-1 dark:ring-white/5"
                :aria-label="title"
            >
                <p
                    v-if="!options.length"
                    class="py-8 text-center text-[14px] text-muted-foreground"
                >
                    {{ emptyTitle }}
                </p>
                <table v-else class="w-full text-left text-[14px]">
                    <thead>
                        <tr
                            class="border-b text-[13px] text-muted-foreground [&_th]:px-2 [&_th]:py-2.5 [&_th]:font-medium"
                        >
                            <th>{{ title }}</th>
                            <th>Status</th>
                            <th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="option in options"
                            :key="option.id"
                            class="border-b last:border-b-0 [&_td]:px-2 [&_td]:py-3"
                        >
                            <td class="font-semibold">{{ option.label }}</td>
                            <td>
                                <StatusBadge
                                    :status="
                                        option.active ? 'active' : 'archived'
                                    "
                                    :label="
                                        option.active ? 'Active' : 'Archived'
                                    "
                                    :tone="
                                        option.active ? 'success' : 'neutral'
                                    "
                                />
                            </td>
                            <td class="text-right">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    class="rounded-full"
                                    @click="openRename(option)"
                                    >Edit<span class="sr-only">
                                        {{ option.label }}</span
                                    ></Button
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
                <CompactPagination
                    v-if="pagination.lastPage > 1"
                    class="mt-3"
                    :current-page="pagination.currentPage"
                    :last-page="pagination.lastPage"
                    :total="pagination.total"
                    @change="go"
                />
            </section>
        </div>
        <Dialog :open="adding" @update:open="adding = $event">
            <DialogContent
                class="confirm-card form-card sm:max-w-[480px]"
                data-testid="add-option-dialog"
            >
                <DialogTitle>Add {{ title?.toLowerCase() }}</DialogTitle>
                <ConfirmHero
                    label="Medicine details"
                    :value="`New ${title?.toLowerCase()}`"
                    :detail="
                        batch
                            ? 'Add more than one at a time'
                            : 'For future selections'
                    "
                />
                <form @submit.prevent="save">
                    <div class="form-panel">
                        <DialogDescription class="sr-only">{{
                            batch
                                ? `You can add more than one ${title?.toLowerCase()} at one time`
                                : 'Add an option for future selections.'
                        }}</DialogDescription>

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
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="addForm.processing"
                            @click="adding = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="addForm.processing"
                            >Add new</Button
                        >
                    </div>
                </form></DialogContent
            >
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
            class="confirm-card form-card sm:max-w-[480px]"
            data-testid="rename-option-dialog"
        >
            <DialogTitle>Edit {{ title?.toLowerCase() }}</DialogTitle>
            <ConfirmHero
                :label="title"
                :value="renamingName"
                detail="Saved medicines and prescriptions keep their text"
            />
            <form @submit.prevent="rename">
                <div class="form-panel">
                    <DialogDescription
                        >Changes future selections only. Saved medicines and
                        prescriptions keep their text.</DialogDescription
                    ><label class="block text-[12px] font-semibold"
                        ><span>{{ title }} name</span
                        ><input
                            v-model="renameForm.label"
                            required
                            maxlength="200"
                            class="mt-1.5"
                            :class="inputClass" /></label
                    ><InputError
                        :message="renameForm.errors.label"
                    /><InputError :message="generalError" />
                    <div v-if="selected" class="form-more">
                        <button
                            type="button"
                            :class="selected.active && 'text-destructive'"
                            @click="
                                renaming = false;
                                toggle(selected);
                            "
                        >
                            {{ selected.active ? 'Archive' : 'Restore' }}
                        </button>
                    </div>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="renameForm.processing"
                        @click="renaming = false"
                        >Cancel</Button
                    >
                    <Button type="submit" :disabled="renameForm.processing"
                        >Save</Button
                    >
                </div>
            </form></DialogContent
        >
    </Dialog>
</template>
