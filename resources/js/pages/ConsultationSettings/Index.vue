<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Ellipsis, X } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import ClinicSettingsTabs from '@/components/settings/ClinicSettingsTabs.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState } from '@/components/ui/state';
import { Switch } from '@/components/ui/switch';
import { OperationalTable } from '@/components/ui/table';

type Preset = {
    id: number;
    name: string;
    icd10Code: string | null;
    status: 'draft' | 'approved';
    active: boolean;
    lockVersion: number;
};
const props = defineProps<{
    branchId: number;
    status: string;
    q: string;
    canCheckoutSettings: boolean;
    counts: { all: number; active: number; archived: number };
    presets: Preset[];
    pagination: { currentPage: number; lastPage: number; total: number };
}>();
const page = usePage();
const search = ref(props.q);
// On a phone the search opens from its icon; from 768 px it is always shown.
const searching = ref(Boolean(props.q));
watch(
    () => props.q,
    (value) => {
        search.value = value;
    },
);
const modules = [
    {
        name: 'Antenatal record (Buku Pink)',
        description:
            'Record pregnancy details, antenatal readings, scans and the next visit, per pregnancy.',
    },
    {
        name: 'Dental chart',
        description:
            'Chart tooth and surface findings during a consultation, and keep a running chart per patient.',
    },
    {
        name: 'NCD follow-up',
        description:
            'Follow up patients with diabetes, hypertension and other chronic conditions.',
    },
];

// Page review (owner pick C, 9 Dec 2026): sections on the left, the list in the middle and one form on the right.
const section = ref<'diagnoses' | 'modules'>('diagnoses');
const sections = computed(() => [
    { key: 'diagnoses' as const, label: 'Diagnoses', count: props.counts.all },
    {
        key: 'modules' as const,
        label: 'Clinical modules',
        count: modules.length,
    },
]);
const statusTabs = computed(() =>
    (['all', 'active', 'archived'] as const).map((tab) => ({
        tab,
        count: props.counts[tab],
    })),
);
const cardClass =
    'min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';

// The side panel shows one form: the diagnosis you clicked, or Add diagnosis. Below 1280 px Add opens from the button.
const showAdd = ref(false);
const selectedId = ref<number | null>(null);
const selected = computed(
    () =>
        props.presets.find((preset) => preset.id === selectedId.value) ?? null,
);
const addForm = useForm({
    expected_branch_id: props.branchId,
    idempotency_key: crypto.randomUUID(),
    names: [''],
    codes: [''],
});
const renameForm = useForm({
    expected_branch_id: props.branchId,
    idempotency_key: crypto.randomUUID(),
    lock_version: 1,
    name: '',
    icd10_code: '',
});
const busy = ref<number | null>(null);
const statusKeys = new Map<string, string>();
const generalError = computed(
    () =>
        page.props.errors?.preset ||
        page.props.errors?.expected_branch_id ||
        page.props.errors?.idempotency_key ||
        page.props.errors?.status ||
        page.props.errors?.q,
);
const go = (number = 1, status = props.status) =>
    router.get(
        '/consultation-settings',
        {
            status,
            q: search.value || undefined,
            page: number > 1 ? number : undefined,
        },
        { preserveScroll: true, preserveState: true },
    );
const mutationUrl = (path: string) =>
    `${path}?${new URLSearchParams({ status: props.status, q: props.q }).toString()}`;
const bringIntoView = async (id: string) => {
    // Below 1280 px the side panel sits under the list, so bring it into view.
    if (window.matchMedia('(max-width: 1279px)').matches) {
        await nextTick();
        document.getElementById(id)?.scrollIntoView({ block: 'start' });
    }
};
const openAdd = async () => {
    section.value = 'diagnoses';
    selectedId.value = null;
    showAdd.value = true;
    await nextTick();
    document.getElementById('add-diagnosis-name-0')?.focus();
    await bringIntoView('add-diagnosis-title');
};
const save = () =>
    addForm.post(mutationUrl('/consultation-settings/diagnoses'), {
        preserveScroll: true,
        onSuccess: () => {
            addForm.reset();
            addForm.clearErrors();
            addForm.expected_branch_id = props.branchId;
            addForm.idempotency_key = crypto.randomUUID();
            showAdd.value = false;
        },
    });
const fillRename = (preset: Preset) => {
    renameForm.clearErrors();
    renameForm.name = preset.name;
    renameForm.icd10_code = preset.icd10Code ?? '';
    renameForm.lock_version = preset.lockVersion;
    renameForm.expected_branch_id = props.branchId;
    renameForm.idempotency_key = crypto.randomUUID();
};
const openRename = async (preset: Preset) => {
    selectedId.value = preset.id;
    fillRename(preset);
    await bringIntoView('selected-diagnosis-title');
};
// A row opens from anywhere in it (owner rule, 9 Dec); its switch, menu and links keep their own click.
const onRow = (event: MouseEvent, preset: Preset) => {
    if (
        (event.target as HTMLElement | null)?.closest('a, button, input') ||
        window.getSelection?.()?.toString()
    ) {
        return;
    }

    void openRename(preset);
};
const closeSelected = () => {
    selectedId.value = null;
};
watch(selected, (preset, previous) => {
    // A saved change or an archive reloads the row with a new lock version; keep the open form in step.
    if (
        preset &&
        (!previous ||
            preset.id !== previous.id ||
            preset.lockVersion !== previous.lockVersion)
    ) {
        fillRename(preset);
    }
});
const rename = () => {
    if (!selected.value) {
        return;
    }

    renameForm.patch(
        mutationUrl(
            `/consultation-settings/diagnoses/${selected.value.id}/rename`,
        ),
        { preserveScroll: true },
    );
};
const toggle = (preset: Preset) => {
    if (busy.value !== null) {
        return;
    }

    busy.value = preset.id;
    const token = `${preset.id}:${preset.lockVersion}:${!preset.active}`;
    const key = statusKeys.get(token) ?? crypto.randomUUID();
    statusKeys.set(token, key);
    router.patch(
        mutationUrl(`/consultation-settings/diagnoses/${preset.id}/active`),
        {
            expected_branch_id: props.branchId,
            lock_version: preset.lockVersion,
            active: !preset.active,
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
const nameError = (index: number) =>
    (addForm.errors as Record<string, string>)[`names.${index}`];
const presetEmptyTitle = computed(() =>
    props.q
        ? `No preset diagnoses match "${props.q}"`
        : 'No preset diagnoses yet',
);
const presetEmptyDescription = computed(() =>
    props.q ? 'Try another search.' : 'Add one with Add diagnosis.',
);
</script>

<template>
    <Head title="Consultation settings" />
    <PageFrame>
        <PageHeader
            title="Consultation settings"
            description="Preset diagnoses the doctor picks from while typing."
        >
            <template #back>
                <BackLink href="/clinic-management" label="Clinic Management" />
            </template>
        </PageHeader>
        <ClinicSettingsTabs current="consultation" />
        <div
            class="grid min-w-0 items-start gap-4 lg:grid-cols-[240px_minmax(0,1fr)] xl:grid-cols-[240px_minmax(0,1fr)_320px]"
        >
            <nav
                aria-label="Consultation settings sections"
                class="flex min-w-0 [scrollbar-width:none] gap-1 overflow-x-auto rounded-2xl bg-card p-2 shadow-card lg:col-start-1 lg:row-span-2 lg:row-start-1 lg:flex-col lg:overflow-visible lg:p-3 dark:ring-1 dark:ring-white/5"
            >
                <button
                    v-for="item in sections"
                    :key="item.key"
                    type="button"
                    :aria-current="section === item.key ? 'true' : undefined"
                    :class="[
                        'flex min-h-11 shrink-0 items-center gap-2.5 rounded-[10px] px-3 text-left text-sm whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10',
                        section === item.key
                            ? 'bg-primary/10 font-semibold text-link'
                            : 'text-foreground hover:bg-muted',
                    ]"
                    @click="section = item.key"
                >
                    <span class="flex-1">{{ item.label }}</span>
                    <span
                        class="min-w-6 rounded-full bg-primary px-2 text-center text-[12.5px] font-semibold text-primary-foreground tabular-nums"
                        >{{ item.count }}</span
                    >
                </button>
                <p
                    v-if="canCheckoutSettings"
                    class="hidden border-t px-3 pt-3 text-[13px] text-muted-foreground lg:block"
                >
                    Related:
                    <Link
                        href="/checkout-settings"
                        class="font-medium text-link hover:underline"
                        >Panel Setup</Link
                    >
                </p>
            </nav>

            <div
                class="flex min-w-0 flex-col gap-4 lg:col-start-2 lg:row-start-1"
                :class="section === 'modules' && 'xl:col-end-4'"
            >
                <template v-if="section === 'diagnoses'">
                    <div
                        class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                        data-test="diagnosis-top-card"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <p class="text-[17px] font-semibold">
                                <span class="tabular-nums">{{
                                    counts.all
                                }}</span>
                                preset
                                {{
                                    counts.all === 1 ? 'diagnosis' : 'diagnoses'
                                }}
                            </p>
                            <Button class="min-h-11 lg:min-h-9" @click="openAdd"
                                >Add diagnosis</Button
                            >
                        </div>
                        <ul
                            class="mt-3 grid grid-cols-2 gap-3"
                            aria-label="Diagnosis counts"
                        >
                            <li class="rounded-xl bg-card/70 p-3">
                                <span
                                    class="block text-xl font-semibold tabular-nums"
                                    >{{ counts.active }}</span
                                >
                                <span class="text-[13px] text-muted-foreground"
                                    >Active</span
                                >
                            </li>
                            <li class="rounded-xl bg-card/70 p-3">
                                <span
                                    class="block text-xl font-semibold tabular-nums"
                                    >{{ counts.archived }}</span
                                >
                                <span class="text-[13px] text-muted-foreground"
                                    >Archived</span
                                >
                            </li>
                        </ul>
                    </div>
                    <section :class="cardClass" class="space-y-4">
                        <div>
                            <h2 class="text-[17px] font-semibold">
                                Diagnosis list
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                Add, rename and archive your preset diagnoses.
                            </p>
                        </div>
                        <p
                            v-if="generalError"
                            role="alert"
                            class="rounded border border-destructive p-3 text-sm text-destructive"
                        >
                            {{ generalError }}
                        </p>
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <nav
                                aria-label="Diagnosis status tabs"
                                class="inline-flex gap-0.5 rounded-full bg-muted p-[3px]"
                            >
                                <SlidingPill />
                                <button
                                    v-for="{ tab, count } in statusTabs"
                                    :key="tab"
                                    type="button"
                                    class="inline-flex items-center gap-1.5"
                                    :aria-current="
                                        status === tab ? 'page' : undefined
                                    "
                                    :class="[
                                        'min-h-11 rounded-full px-4 text-[13px] font-medium capitalize lg:min-h-8',
                                        status === tab
                                            ? 'bg-card font-semibold text-foreground shadow-card'
                                            : 'text-muted-foreground',
                                    ]"
                                    @click="go(1, tab)"
                                >
                                    {{ tab }}
                                    <span
                                        class="min-w-5 rounded-full bg-primary px-1.5 text-center text-[11px] font-semibold text-primary-foreground tabular-nums"
                                        >{{ count }}</span
                                    >
                                </button>
                            </nav>
                            <span v-if="!searching" class="md:hidden"
                                ><Button
                                    variant="ghost"
                                    size="sm"
                                    aria-label="Search diagnoses"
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
                                        <path d="m16 16 4 4" /></svg></Button
                            ></span>
                            <form
                                class="min-w-0 items-center gap-2"
                                :class="searching ? 'flex' : 'hidden md:flex'"
                                @submit.prevent="go()"
                            >
                                <label
                                    for="preset-search"
                                    class="text-xs font-medium md:sr-only"
                                    >Search diagnoses</label
                                ><input
                                    id="preset-search"
                                    v-model="search"
                                    type="search"
                                    maxlength="200"
                                    placeholder="Search diagnoses"
                                    class="h-11 w-full min-w-0 rounded-[10px] border border-input bg-field-fill px-3 text-sm md:w-56 lg:h-9"
                                /><Button
                                    type="submit"
                                    variant="ghost"
                                    size="sm"
                                    aria-label="Search diagnoses"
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
                        </div>
                        <section
                            class="mt-4 grid grid-cols-1 gap-3 md:hidden"
                            aria-label="Preset diagnoses"
                            data-testid="settings-cards"
                        >
                            <EmptyState
                                v-if="presets.length === 0"
                                :title="presetEmptyTitle"
                                :description="presetEmptyDescription"
                            />
                            <article
                                v-for="preset in presets"
                                :key="preset.id"
                                class="grid min-w-0 cursor-pointer grid-cols-1 gap-3 rounded-xl border bg-card p-4"
                                :class="
                                    selectedId === preset.id && 'row-chosen'
                                "
                                data-testid="settings-card"
                                @click="onRow($event, preset)"
                            >
                                <div
                                    class="flex items-start justify-between gap-2"
                                >
                                    <p
                                        class="min-w-0 text-sm font-medium [overflow-wrap:anywhere]"
                                    >
                                        <button
                                            type="button"
                                            class="min-h-11 text-left"
                                            :class="
                                                selectedId === preset.id &&
                                                'font-semibold'
                                            "
                                            :aria-pressed="
                                                selectedId === preset.id
                                            "
                                            @click="openRename(preset)"
                                        >
                                            {{ preset.name }}
                                        </button>
                                        <span
                                            v-if="
                                                preset.icd10Code ||
                                                preset.status === 'draft'
                                            "
                                            class="mt-0.5 flex flex-wrap items-center gap-x-2 text-[13px] font-normal text-muted-foreground"
                                            data-testid="row-detail"
                                            ><span v-if="preset.icd10Code"
                                                >ICD-10
                                                {{ preset.icd10Code }}</span
                                            ><span
                                                v-if="preset.status === 'draft'"
                                                class="inline-flex items-center gap-1.5"
                                                ><span
                                                    class="size-1.5 rounded-full bg-muted-foreground"
                                                    aria-hidden="true"
                                                />Waiting for doctor
                                                review</span
                                            ></span
                                        >
                                    </p>
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                class="min-h-11 min-w-11 shrink-0"
                                                :aria-label="`More actions for ${preset.name}`"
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
                                                @select="openRename(preset)"
                                                >Rename</DropdownMenuItem
                                            >
                                            <DropdownMenuItem
                                                v-if="preset.active"
                                                @select="toggle(preset)"
                                                >Archive</DropdownMenuItem
                                            >
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                                <div class="flex items-center gap-3">
                                    <Switch
                                        :model-value="preset.active"
                                        :label="`${preset.active ? 'Archive' : 'Restore'} ${preset.name}`"
                                        on-word="Active"
                                        off-word="Archived"
                                        hide-word
                                        :disabled="busy !== null"
                                        @update:model-value="toggle(preset)"
                                    />
                                    <span
                                        class="text-sm"
                                        data-testid="status-word"
                                        >{{
                                            preset.active
                                                ? 'Active'
                                                : 'Archived'
                                        }}</span
                                    >
                                </div>
                            </article>
                        </section>
                        <div class="mt-4 hidden min-w-0 md:block">
                            <OperationalTable
                                label="Preset diagnoses"
                                class="[&_table]:table-fixed"
                                :columns="3"
                                :empty="presets.length === 0"
                                :empty-message="`${presetEmptyTitle}. ${presetEmptyDescription}`"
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
                                    <tr
                                        v-for="preset in presets"
                                        :key="preset.id"
                                        class="cursor-pointer"
                                        :class="
                                            selectedId === preset.id
                                                ? 'row-chosen'
                                                : 'hover:bg-muted/40'
                                        "
                                        @click="onRow($event, preset)"
                                    >
                                        <td class="[overflow-wrap:anywhere]">
                                            <button
                                                type="button"
                                                class="text-left underline-offset-2 hover:underline"
                                                :class="
                                                    selectedId === preset.id
                                                        ? 'font-semibold'
                                                        : 'font-medium'
                                                "
                                                :aria-pressed="
                                                    selectedId === preset.id
                                                "
                                                @click="openRename(preset)"
                                            >
                                                {{ preset.name }}
                                            </button>
                                            <span
                                                v-if="
                                                    preset.icd10Code ||
                                                    preset.status === 'draft'
                                                "
                                                class="mt-0.5 flex flex-wrap items-center gap-x-2 text-[13px] text-muted-foreground"
                                                data-testid="row-detail"
                                                ><span v-if="preset.icd10Code"
                                                    >ICD-10
                                                    {{ preset.icd10Code }}</span
                                                ><span
                                                    v-if="
                                                        preset.status ===
                                                        'draft'
                                                    "
                                                    class="inline-flex items-center gap-1.5"
                                                    ><span
                                                        class="size-1.5 rounded-full bg-muted-foreground"
                                                        aria-hidden="true"
                                                    />Waiting for doctor
                                                    review</span
                                                ></span
                                            >
                                        </td>
                                        <td>
                                            <div
                                                class="flex items-center gap-3"
                                            >
                                                <Switch
                                                    :model-value="preset.active"
                                                    :label="`${preset.active ? 'Archive' : 'Restore'} ${preset.name}`"
                                                    on-word="Active"
                                                    off-word="Archived"
                                                    hide-word
                                                    :disabled="busy !== null"
                                                    @update:model-value="
                                                        toggle(preset)
                                                    "
                                                />
                                                <span
                                                    class="text-sm"
                                                    data-testid="status-word"
                                                    >{{
                                                        preset.active
                                                            ? 'Active'
                                                            : 'Archived'
                                                    }}</span
                                                >
                                            </div>
                                        </td>
                                        <td class="text-right">
                                            <DropdownMenu>
                                                <DropdownMenuTrigger as-child>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        class="size-9"
                                                        :aria-label="`More actions for ${preset.name}`"
                                                        :disabled="
                                                            busy !== null
                                                        "
                                                        data-action="row-menu"
                                                    >
                                                        <Ellipsis
                                                            class="size-4"
                                                            aria-hidden="true"
                                                        />
                                                    </Button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent
                                                    align="end"
                                                >
                                                    <DropdownMenuItem
                                                        @select="
                                                            openRename(preset)
                                                        "
                                                        >Rename</DropdownMenuItem
                                                    >
                                                    <DropdownMenuItem
                                                        v-if="preset.active"
                                                        @select="toggle(preset)"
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
                            v-if="pagination.total > 0"
                            class="mt-4"
                            :current-page="pagination.currentPage"
                            :last-page="pagination.lastPage"
                            :total="pagination.total"
                            @change="go"
                        />
                    </section>
                </template>

                <section v-else :class="cardClass">
                    <h2 class="text-[17px] font-semibold">Clinical modules</h2>
                    <p class="text-sm text-muted-foreground">
                        Turn on the record types your practice uses. They stay
                        off for general practice.
                    </p>
                    <div class="mt-3 divide-y">
                        <div
                            v-for="module in modules"
                            :key="module.name"
                            class="flex items-center justify-between gap-4 py-3"
                        >
                            <div class="min-w-0">
                                <p class="text-sm font-semibold">
                                    {{ module.name }}
                                </p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ module.description }}
                                </p>
                                <p
                                    class="mt-1 text-xs font-medium text-muted-foreground"
                                >
                                    Not available yet
                                </p>
                            </div>
                            <Switch
                                :model-value="false"
                                :label="module.name"
                                disabled
                            />
                        </div>
                    </div>
                </section>
            </div>

            <aside
                v-if="section === 'diagnoses'"
                class="min-w-0 lg:col-start-2 xl:col-start-3 xl:row-start-1"
            >
                <section
                    v-if="selected"
                    :class="cardClass"
                    aria-labelledby="selected-diagnosis-title"
                >
                    <div class="flex items-start justify-between gap-2">
                        <h2
                            id="selected-diagnosis-title"
                            class="text-[17px] font-semibold [overflow-wrap:anywhere]"
                        >
                            Selected: {{ selected.name }}
                        </h2>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="-mt-1 -mr-2 size-11 shrink-0 lg:size-9"
                            aria-label="Close and show Add diagnosis"
                            @click="closeSelected"
                        >
                            <X class="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Changes the preset name only. Saved encounter diagnoses
                        keep their text.
                    </p>
                    <form class="mt-3 grid gap-4" @submit.prevent="rename">
                        <label class="grid gap-2 text-sm font-medium">
                            <span
                                >Diagnosis<span
                                    class="text-destructive"
                                    aria-hidden="true"
                                >
                                    *</span
                                ></span
                            >
                            <input
                                v-model="renameForm.name"
                                required
                                maxlength="500"
                                class="h-11 rounded-[10px] border border-input bg-field-fill px-3 font-normal lg:h-9"
                            />
                            <InputError :message="renameForm.errors.name" />
                        </label>
                        <label class="grid gap-2 text-sm font-medium">
                            <span
                                >ICD-10 code
                                <span class="font-normal text-muted-foreground"
                                    >(optional)</span
                                ></span
                            >
                            <input
                                v-model="renameForm.icd10_code"
                                maxlength="20"
                                placeholder="For example R50.9"
                                class="h-11 rounded-[10px] border border-input bg-field-fill px-3 font-normal lg:h-9"
                            />
                            <InputError
                                :message="renameForm.errors.icd10_code"
                            />
                        </label>
                        <p class="text-[13px] text-muted-foreground">
                            A changed name or code goes back to a doctor for
                            review before it is offered while typing.
                        </p>
                        <InputError :message="generalError" />
                        <div class="flex flex-wrap gap-2">
                            <Button
                                type="submit"
                                class="min-h-11 lg:min-h-9"
                                :disabled="renameForm.processing"
                                >Save</Button
                            >
                            <Button
                                type="button"
                                variant="outline"
                                class="min-h-11 lg:min-h-9"
                                :disabled="busy !== null"
                                @click="toggle(selected)"
                                >{{
                                    selected.active ? 'Archive' : 'Restore'
                                }}</Button
                            >
                        </div>
                    </form>
                </section>
                <section
                    v-else
                    :class="[cardClass, showAdd ? '' : 'hidden xl:block']"
                    aria-labelledby="add-diagnosis-title"
                >
                    <h2
                        id="add-diagnosis-title"
                        class="text-[17px] font-semibold"
                    >
                        Add diagnosis
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        You can add more than one diagnosis at one time
                    </p>
                    <form class="mt-3 grid gap-4" @submit.prevent="save">
                        <div
                            v-for="(_, index) in addForm.names"
                            :key="index"
                            class="grid gap-3"
                        >
                            <label class="grid gap-2 text-sm font-medium">
                                <span
                                    >Diagnosis<span
                                        class="text-destructive"
                                        aria-hidden="true"
                                    >
                                        *</span
                                    ></span
                                >
                                <input
                                    :id="`add-diagnosis-name-${index}`"
                                    v-model="addForm.names[index]"
                                    required
                                    maxlength="500"
                                    placeholder="Enter diagnosis name"
                                    class="h-11 rounded-[10px] border border-input bg-field-fill px-3 font-normal lg:h-9"
                                />
                                <InputError :message="nameError(index)" />
                            </label>
                            <label class="grid gap-2 text-sm font-medium">
                                <span
                                    >ICD-10 code
                                    <span
                                        class="font-normal text-muted-foreground"
                                        >(optional)</span
                                    ></span
                                >
                                <input
                                    v-model="addForm.codes[index]"
                                    maxlength="20"
                                    placeholder="For example R50.9"
                                    class="h-11 rounded-[10px] border border-input bg-field-fill px-3 font-normal lg:h-9"
                                />
                                <InputError
                                    :message="addForm.errors[`codes.${index}`]"
                                />
                            </label>
                        </div>
                        <InputError :message="addForm.errors.names" />
                        <InputError :message="generalError" />
                        <Button
                            type="button"
                            variant="outline"
                            class="min-h-11 w-fit lg:min-h-9"
                            :disabled="
                                addForm.names.length >= 20 || addForm.processing
                            "
                            @click="
                                addForm.names.push('');
                                addForm.codes.push('');
                            "
                            >Add more diagnosis</Button
                        >
                        <Button
                            type="submit"
                            class="min-h-11 lg:min-h-9"
                            :disabled="addForm.processing"
                            >Add diagnosis</Button
                        >
                    </form>
                </section>
            </aside>
        </div>
    </PageFrame>
</template>
