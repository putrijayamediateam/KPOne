<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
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
import { PageFrame } from '@/components/ui/page-frame';
import { CompactPagination } from '@/components/ui/pagination';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';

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
watch(
    () => props.q,
    (value) => {
        search.value = value;
    },
);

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
</script>

<template>
    <Head title="Consultation settings" />
    <PageFrame width="default">
        <SettingsFrame current="consultation" />
        <div class="flex min-w-0 flex-col gap-4">
            <Teleport defer to="#settings-actions"
                ><Button data-testid="add-diagnosis" @click="openAdd"
                    >Add diagnosis</Button
                ></Teleport
            >
            <p
                v-if="generalError"
                role="alert"
                class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
            >
                {{ generalError }}
            </p>
            <div class="flex flex-wrap items-center gap-3">
                <OperationalTabs
                    :model-value="status"
                    :tabs="[
                        { value: 'all', label: 'All', count: counts.all },
                        {
                            value: 'active',
                            label: 'Active',
                            count: counts.active,
                        },
                        {
                            value: 'archived',
                            label: 'Archived',
                            count: counts.archived,
                        },
                    ]"
                    label="Status"
                    variant="pill"
                    class="w-fit max-w-full"
                    @update:model-value="(v) => go(1, v)"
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
                        id="preset-search"
                        v-model="search"
                        type="search"
                        maxlength="200"
                        :aria-label="'Search diagnoses'"
                        :placeholder="'Search diagnoses'"
                        class="h-11 w-full rounded-[10px] border border-input bg-card pr-3 pl-9 text-[14px] outline-none focus:border-ring focus:ring-2 focus:ring-ring/20 lg:h-10"
                    />
                </form>
            </div>
            <section
                class="min-w-0 rounded-2xl bg-card p-3 shadow-card sm:p-4 dark:ring-1 dark:ring-white/5"
                aria-label="Diagnosis list"
            >
                <p
                    v-if="!presets.length"
                    class="py-8 text-center text-[14px] text-muted-foreground"
                >
                    {{ presetEmptyTitle }}
                </p>
                <table v-else class="w-full text-left text-[14px]">
                    <thead>
                        <tr
                            class="border-b text-[13px] text-muted-foreground [&_th]:px-2 [&_th]:py-2.5 [&_th]:font-medium"
                        >
                            <th>Diagnosis</th>
                            <th class="max-md:hidden">ICD-10 code</th>
                            <th>Status</th>
                            <th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="preset in presets"
                            :key="preset.id"
                            class="cursor-pointer border-b last:border-b-0 hover:bg-muted/60 [&_td]:px-2 [&_td]:py-3"
                            @click="onRow($event, preset)"
                        >
                            <td>
                                <span class="font-semibold">{{
                                    preset.name
                                }}</span
                                ><span
                                    v-if="preset.icd10Code"
                                    class="block text-[13px] text-muted-foreground md:hidden"
                                    >{{ preset.icd10Code }}</span
                                >
                            </td>
                            <td class="tabular-nums max-md:hidden">
                                {{ preset.icd10Code ?? '—' }}
                            </td>
                            <td>
                                <StatusBadge
                                    :status="preset.status"
                                    :label="
                                        !preset.active
                                            ? 'Archived'
                                            : preset.status === 'draft'
                                              ? 'Pending review'
                                              : 'Active'
                                    "
                                    :tone="
                                        !preset.active
                                            ? 'neutral'
                                            : preset.status === 'draft'
                                              ? 'warning'
                                              : 'success'
                                    "
                                />
                            </td>
                            <td class="text-right">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    class="rounded-full"
                                    @click="openRename(preset)"
                                    >Edit<span class="sr-only">
                                        {{ preset.name }}</span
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
            <Dialog
                :open="selected !== null"
                @update:open="(open) => !open && closeSelected()"
            >
                <DialogContent
                    class="confirm-card form-card sm:max-w-[480px]"
                    v-if="selected"
                    data-testid="rename-diagnosis-dialog"
                >
                    <DialogTitle>Edit diagnosis</DialogTitle>
                    <ConfirmHero
                        label="Diagnosis"
                        :value="selected.name"
                        detail="Saved diagnoses keep their text"
                    />
                    <form @submit.prevent="rename">
                        <div class="form-panel">
                            <DialogDescription
                                >Changes the preset name only. Saved encounter
                                diagnoses keep their text.</DialogDescription
                            ><label class="grid gap-2 text-sm font-medium">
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
                            <div class="form-more">
                                <Button
                                    type="button"
                                    variant="outline"
                                    :class="
                                        selected.active
                                            ? 'text-destructive'
                                            : ''
                                    "
                                    :disabled="busy !== null"
                                    @click="toggle(selected)"
                                    >{{
                                        selected.active ? 'Archive' : 'Restore'
                                    }}</Button
                                >
                            </div>
                        </div>
                        <div class="confirm-actions">
                            <Button
                                type="button"
                                variant="outline"
                                @click="closeSelected"
                                >Cancel</Button
                            >
                            <Button
                                type="submit"
                                :disabled="renameForm.processing"
                                >Save</Button
                            >
                        </div>
                    </form></DialogContent
                >
            </Dialog>
            <Dialog :open="showAdd" @update:open="showAdd = $event">
                <DialogContent
                    class="confirm-card form-card sm:max-w-[480px]"
                    data-testid="add-diagnosis-dialog"
                >
                    <DialogTitle>Add diagnosis</DialogTitle>
                    <ConfirmHero
                        label="Diagnosis list"
                        value="New diagnosis"
                        detail="Add more than one at a time"
                    />
                    <form @submit.prevent="save">
                        <div class="form-panel">
                            <DialogDescription
                                >You can add more than one diagnosis at one
                                time</DialogDescription
                            >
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
                        </div>
                        <div class="confirm-actions">
                            <Button
                                type="button"
                                variant="outline"
                                @click="showAdd = false"
                                >Cancel</Button
                            >
                            <Button type="submit" :disabled="addForm.processing"
                                >Add diagnosis</Button
                            >
                        </div>
                    </form></DialogContent
                >
            </Dialog>
        </div>
    </PageFrame>
</template>
