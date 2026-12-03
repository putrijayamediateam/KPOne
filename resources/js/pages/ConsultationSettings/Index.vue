<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Ellipsis } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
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
// Demo layout: the Add diagnosis and Selected panels sit beside the list. Below 1280 px the Add panel opens from the button.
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
const openAdd = async () => {
    showAdd.value = true;
    await nextTick();
    document.getElementById('add-diagnosis-name-0')?.focus();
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

    // Below 1280 px the Selected panel sits under the list, so bring it into view.
    if (window.matchMedia('(max-width: 1279px)').matches) {
        await nextTick();
        document
            .getElementById('selected-diagnosis-title')
            ?.scrollIntoView({ block: 'nearest' });
    }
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
        <nav
            aria-label="Clinic settings"
            class="inline-flex max-w-full [scrollbar-width:none] items-center gap-0.5 self-start overflow-x-auto rounded-full bg-muted p-[3px] [&>*]:shrink-0 [&>*]:whitespace-nowrap"
        >
            <span
                aria-disabled="true"
                class="flex min-h-11 items-center rounded-full px-4 text-[13px] font-medium text-muted-foreground lg:min-h-8"
                >Registration settings</span
            >
            <span
                aria-current="page"
                class="flex min-h-11 items-center rounded-full bg-card px-4 text-[13px] font-semibold text-foreground shadow-card lg:min-h-8"
                >Consultation settings</span
            >
            <Link
                href="/consultation-settings/phrases"
                class="flex min-h-11 items-center rounded-full px-4 text-[13px] font-medium text-foreground hover:bg-card/60 lg:min-h-8"
                >Prescribing phrases</Link
            >
            <Link
                v-if="canCheckoutSettings"
                href="/checkout-settings"
                class="flex min-h-11 items-center rounded-full px-4 text-[13px] font-medium text-foreground hover:bg-card/60 lg:min-h-8"
                >Panel Setup</Link
            >
            <span
                v-else
                aria-disabled="true"
                class="flex min-h-11 items-center rounded-full px-4 text-[13px] font-medium text-muted-foreground lg:min-h-8"
                >Panel Setup</span
            >
        </nav>
        <div class="min-w-0 space-y-4">
            <p class="text-[13px] text-muted-foreground">
                Clinic Management <span class="mx-2">/</span> Consultation
                settings
            </p>
            <PageHeader title="Consultation settings" />
            <ul class="grid grid-cols-3 gap-3" aria-label="Diagnosis counts">
                <li
                    v-for="item in [
                        { key: 'all', value: counts.all, label: 'Diagnoses' },
                        {
                            key: 'active',
                            value: counts.active,
                            label: 'Active',
                        },
                        {
                            key: 'archived',
                            value: counts.archived,
                            label: 'Archived',
                        },
                    ]"
                    :key="item.key"
                    class="flex items-baseline gap-2 rounded-[14px] px-4 py-3"
                    :class="
                        item.key === 'all'
                            ? 'bg-gradient-to-r from-[#007aff] to-[#0a84ff] text-white'
                            : 'bg-card shadow-card'
                    "
                >
                    <span class="text-xl font-semibold tabular-nums">{{
                        item.value
                    }}</span>
                    <span
                        class="text-[13px]"
                        :class="
                            item.key === 'all'
                                ? 'text-white/90'
                                : 'text-muted-foreground'
                        "
                        >{{ item.label }}</span
                    >
                </li>
            </ul>
            <div
                class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_360px]"
            >
                <section
                    class="min-w-0 space-y-4 rounded-[14px] bg-card p-4 shadow-card md:p-5"
                >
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
                        class="mt-4 rounded border border-destructive p-3 text-sm text-destructive"
                    >
                        {{ generalError }}
                    </p>
                    <div
                        class="mt-4 flex flex-wrap items-center justify-between gap-3"
                    >
                        <nav
                            aria-label="Diagnosis status tabs"
                            class="inline-flex gap-0.5 rounded-full bg-muted p-[3px]"
                        >
                            <button
                                v-for="tab in ['all', 'active', 'archived']"
                                :key="tab"
                                type="button"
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
                            </button>
                        </nav>
                        <div
                            class="mb-2 ml-auto flex max-w-full items-center gap-2"
                        >
                            <form
                                v-if="searching"
                                class="flex min-w-0 items-center gap-2"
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
                                    class="h-9 min-w-0 rounded-md border bg-background px-3 text-sm"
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
                            <Button
                                v-else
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
                                    <path d="m16 16 4 4" /></svg
                            ></Button>
                            <Button size="sm" variant="outline" @click="openAdd"
                                >Add diagnosis</Button
                            >
                        </div>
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
                            class="grid min-w-0 grid-cols-1 gap-3 rounded-xl border bg-card p-4"
                            data-testid="settings-card"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <p
                                    class="min-w-0 text-sm font-medium [overflow-wrap:anywhere]"
                                >
                                    <button
                                        type="button"
                                        class="min-h-11 text-left"
                                        :aria-pressed="selectedId === preset.id"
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
                                            >ICD-10 {{ preset.icd10Code }}</span
                                        ><span
                                            v-if="preset.status === 'draft'"
                                            class="inline-flex items-center gap-1.5"
                                            ><span
                                                class="size-1.5 rounded-full bg-muted-foreground"
                                                aria-hidden="true"
                                            />Waiting for doctor review</span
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
                                        preset.active ? 'Active' : 'Archived'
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
                                <tr v-for="preset in presets" :key="preset.id">
                                    <td class="[overflow-wrap:anywhere]">
                                        <button
                                            type="button"
                                            class="text-left underline-offset-2 hover:underline"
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
                                                v-if="preset.status === 'draft'"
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
                                        <div class="flex items-center gap-3">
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
                <aside class="space-y-4">
                    <section
                        :class="showAdd ? '' : 'hidden xl:block'"
                        class="rounded-[14px] bg-card p-4 shadow-card md:p-5"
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
                                        :message="
                                            addForm.errors[`codes.${index}`]
                                        "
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
                                    addForm.names.length >= 20 ||
                                    addForm.processing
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
                    <section
                        v-if="selected"
                        class="rounded-[14px] bg-card p-4 shadow-card md:p-5"
                        aria-labelledby="selected-diagnosis-title"
                    >
                        <h2
                            id="selected-diagnosis-title"
                            class="text-[17px] font-semibold [overflow-wrap:anywhere]"
                        >
                            Selected: {{ selected.name }}
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Changes the preset name only. Saved encounter
                            diagnoses keep their text.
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
                                    <span
                                        class="font-normal text-muted-foreground"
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
                                    variant="outline"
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
                        class="rounded-[14px] bg-card p-4 shadow-card md:p-5"
                    >
                        <div>
                            <h2 class="text-[17px] font-semibold">
                                Clinical modules
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                Turn on the record types your practice uses.
                                They stay off for general practice.
                            </p>
                        </div>
                        <div
                            class="mt-3 overflow-hidden rounded-[12px] bg-card-quiet"
                        >
                            <div
                                v-for="module in modules"
                                :key="module.name"
                                class="flex items-center justify-between gap-4 border-b px-4 py-3 last:border-b-0"
                            >
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold">
                                        {{ module.name }}
                                    </p>
                                    <p
                                        class="mt-1 text-sm text-muted-foreground"
                                    >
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
                </aside>
            </div>
        </div>
    </PageFrame>
</template>
