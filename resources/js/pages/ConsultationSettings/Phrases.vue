<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import SettingsFrame from '@/components/settings/SettingsFrame.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageFrame } from '@/components/ui/page-frame';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';

type Phrase = {
    id: number;
    kind: string;
    kindLabel: string;
    labelEn: string;
    labelMs: string;
    status: 'draft' | 'approved';
    active: boolean;
    lockVersion: number;
};
const props = defineProps<{
    branchId: number;
    status: string;
    kind: string;
    q: string;
    kinds: { value: string; label: string }[];
    phrases: Phrase[];
    pagination: { currentPage: number; lastPage: number; total: number };
}>();
const page = usePage();
const search = ref(props.q);
const busy = ref<number | null>(null);
const statusKeys = new Map<string, string>();
const MAX = 60;
const generalError = computed(
    () =>
        page.props.errors?.phrase ||
        page.props.errors?.expected_branch_id ||
        page.props.errors?.idempotency_key ||
        page.props.errors?.status ||
        page.props.errors?.kind ||
        page.props.errors?.q,
);
const go = (number = 1, overrides: Record<string, string> = {}) =>
    router.get(
        '/consultation-settings/phrases',
        {
            status: props.status,
            kind: props.kind,
            q: search.value || undefined,
            ...overrides,
            page: number > 1 ? number : undefined,
        },
        { preserveScroll: true, preserveState: true },
    );
const mutationUrl = (path: string) =>
    `${path}?${new URLSearchParams({ status: props.status, kind: props.kind, q: props.q }).toString()}`;
const addForm = useForm({
    expected_branch_id: props.branchId,
    idempotency_key: crypto.randomUUID(),
    kind: 'frequency',
    label_en: '',
    label_ms: '',
});
const editForm = useForm({
    expected_branch_id: props.branchId,
    idempotency_key: crypto.randomUUID(),
    lock_version: 1,
    label_en: '',
    label_ms: '',
});

// Settings rebuild (22 Dec 2026): one list card like Consultation settings; Add and Edit open as pop-ups.
const adding = ref(false);
const editingId = ref<number | null>(null);
const editing = computed(
    () => props.phrases.find((phrase) => phrase.id === editingId.value) ?? null,
);
const openAdd = () => {
    addForm.reset();
    addForm.clearErrors();
    addForm.expected_branch_id = props.branchId;
    addForm.idempotency_key = crypto.randomUUID();
    editingId.value = null;
    adding.value = true;
};
const save = () =>
    addForm.post(mutationUrl('/consultation-settings/phrases'), {
        preserveScroll: true,
        onSuccess: () => {
            adding.value = false;
            addForm.reset();
            addForm.idempotency_key = crypto.randomUUID();
        },
    });
const fillEdit = (phrase: Phrase) => {
    editForm.clearErrors();
    editForm.label_en = phrase.labelEn;
    editForm.label_ms = phrase.labelMs;
    editForm.lock_version = phrase.lockVersion;
    editForm.expected_branch_id = props.branchId;
    editForm.idempotency_key = crypto.randomUUID();
};
const openEdit = (phrase: Phrase) => {
    editingId.value = phrase.id;
    fillEdit(phrase);
};
watch(editing, (phrase, previous) => {
    // An archive or restore reloads the row with a new lock version; keep the open form in step.
    if (
        phrase &&
        previous &&
        phrase.id === previous.id &&
        phrase.lockVersion !== previous.lockVersion
    ) {
        fillEdit(phrase);
    }
});
// A row opens from anywhere in it (owner rule, 9 Dec); its switch and buttons keep their own click.
const onRow = (event: MouseEvent, phrase: Phrase) => {
    if (
        (event.target as HTMLElement | null)?.closest('a, button, input') ||
        window.getSelection?.()?.toString()
    ) {
        return;
    }

    openEdit(phrase);
};
const saveEdit = () => {
    if (!editing.value) {
        return;
    }

    editForm.patch(
        mutationUrl(`/consultation-settings/phrases/${editing.value.id}/edit`),
        {
            preserveScroll: true,
            onSuccess: () => {
                editingId.value = null;
            },
        },
    );
};
const toggle = (phrase: Phrase) => {
    if (busy.value !== null) {
        return;
    }

    busy.value = phrase.id;
    const token = `${phrase.id}:${phrase.lockVersion}:${!phrase.active}`;
    const key = statusKeys.get(token) ?? crypto.randomUUID();
    statusKeys.set(token, key);
    router.patch(
        mutationUrl(`/consultation-settings/phrases/${phrase.id}/active`),
        {
            expected_branch_id: props.branchId,
            lock_version: phrase.lockVersion,
            active: !phrase.active,
            idempotency_key: key,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = null;
            },
        },
    );
};
const kindTabs = computed(() => [
    { value: 'all', label: 'All kinds' },
    ...props.kinds,
]);
const statusTabs = [
    { value: 'all', label: 'All' },
    { value: 'active', label: 'Active' },
    { value: 'archived', label: 'Archived' },
];
const addIncomplete = computed(
    () => !addForm.label_en.trim() || !addForm.label_ms.trim(),
);
const editIncomplete = computed(
    () => !editForm.label_en.trim() || !editForm.label_ms.trim(),
);
const emptyTitle = computed(() =>
    props.q || props.kind !== 'all' || props.status !== 'all'
        ? 'No phrases match.'
        : 'No phrases yet.',
);
const statusChip = (phrase: Phrase) =>
    !phrase.active
        ? {
              label: 'Archived',
              tone: 'bg-black/[0.06] text-[#3a3a3c] dark:bg-white/10 dark:text-zinc-300',
          }
        : phrase.status === 'draft'
          ? {
                label: 'Waiting for doctor review',
                tone: 'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300',
            }
          : {
                label: 'Active',
                tone: 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/15 dark:text-emerald-300',
            };
const inputClass =
    'h-10 w-full rounded-[10px] border-0 !border-[1px] border-solid !border-[#c7c7cc] !bg-white px-3 text-[14px] font-normal shadow-none dark:!border-white/20 dark:!bg-card';
const closeClass =
    'grid size-[34px] shrink-0 place-items-center rounded-full bg-black/[0.06] text-[18px] dark:bg-white/10';
</script>

<template>
    <Head title="Prescribing phrases" />
    <PageFrame width="default">
        <SettingsFrame current="phrases" />
        <section
            class="min-w-0 rounded-[18px] bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="phrases-heading"
        >
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 id="phrases-heading" class="text-[15px] font-bold">
                        Prescribing phrases
                    </h2>
                    <p class="mt-0.5 text-[12px] text-muted-foreground">
                        Up to {{ MAX }} characters each, so it fits the drug
                        label · a doctor reviews each phrase before it is
                        offered while typing
                    </p>
                </div>
                <Button
                    class="min-h-11 shrink-0 lg:min-h-9"
                    data-testid="add-phrase"
                    @click="openAdd"
                    >Add phrase</Button
                >
            </div>

            <div class="mt-4 flex flex-wrap items-center gap-3">
                <nav
                    aria-label="Phrase status"
                    class="inline-flex gap-0.5 rounded-full bg-muted p-[3px]"
                >
                    <SlidingPill />
                    <button
                        v-for="tab in statusTabs"
                        :key="tab.value"
                        type="button"
                        :aria-current="
                            status === tab.value ? 'page' : undefined
                        "
                        :class="[
                            'min-h-11 rounded-full px-4 text-[13px] font-medium lg:min-h-8',
                            status === tab.value
                                ? 'bg-card font-semibold text-foreground shadow-card'
                                : 'text-muted-foreground',
                        ]"
                        @click="go(1, { status: tab.value })"
                    >
                        {{ tab.label }}
                    </button>
                </nav>
                <div class="w-44">
                    <OperationalSelect
                        :model-value="kind"
                        label="Phrase kind"
                        :options="kindTabs"
                        trigger-class="min-h-11 lg:min-h-9"
                        @update:model-value="
                            (value) => go(1, { kind: String(value) })
                        "
                    />
                </div>
                <form
                    class="flex min-w-0 items-center gap-2 md:ml-auto"
                    role="search"
                    @submit.prevent="go(1)"
                >
                    <label for="phrase-search" class="sr-only"
                        >Search phrases</label
                    ><input
                        id="phrase-search"
                        v-model="search"
                        type="search"
                        maxlength="200"
                        placeholder="English or Bahasa Melayu"
                        :class="inputClass"
                        class="md:w-60"
                    /><Button
                        type="submit"
                        variant="outline"
                        class="min-h-11 lg:min-h-9"
                        >Search</Button
                    >
                </form>
            </div>
            <p
                v-if="generalError && !adding && !editing"
                role="alert"
                class="mt-3 rounded border border-destructive p-3 text-sm text-destructive"
            >
                {{ generalError }}
            </p>
            <EmptyState
                v-if="phrases.length === 0"
                class="mt-4"
                :title="emptyTitle"
            />
            <template v-else>
                <ul
                    class="mt-4 grid gap-3 md:hidden"
                    aria-label="Prescribing phrases"
                >
                    <li
                        v-for="phrase in phrases"
                        :key="phrase.id"
                        class="grid cursor-pointer gap-2 rounded-[12px] bg-black/[0.04] p-4 dark:bg-white/[0.06]"
                        data-testid="phrase-row"
                        @click="onRow($event, phrase)"
                    >
                        <p class="text-[12px] text-muted-foreground">
                            {{ phrase.kindLabel }}
                        </p>
                        <p class="text-sm font-semibold break-words">
                            {{ phrase.labelEn }}
                        </p>
                        <p class="text-sm break-words">
                            {{ phrase.labelMs }}
                        </p>
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="rounded-full px-2 py-0.5 text-[12px] font-semibold"
                                :class="statusChip(phrase).tone"
                                data-testid="status-word"
                                >{{ statusChip(phrase).label }}</span
                            >
                            <Button
                                variant="outline"
                                size="sm"
                                class="ml-auto min-h-9 max-lg:min-h-11"
                                :disabled="busy !== null"
                                :aria-label="`Edit ${phrase.labelEn}`"
                                @click="openEdit(phrase)"
                                >Edit</Button
                            >
                            <Button
                                variant="outline"
                                size="sm"
                                class="min-h-9 max-lg:min-h-11"
                                :disabled="busy !== null"
                                :aria-label="`${phrase.active ? 'Archive' : 'Restore'} ${phrase.labelEn}`"
                                @click="toggle(phrase)"
                                >{{
                                    phrase.active ? 'Archive' : 'Restore'
                                }}</Button
                            >
                        </div>
                    </li>
                </ul>
                <div class="mt-4 hidden min-w-0 md:block">
                    <OperationalTable
                        label="Prescribing phrases"
                        class="[&_table]:table-fixed"
                        :columns="4"
                        min-width="0"
                    >
                        <template #head>
                            <tr>
                                <th>Phrase</th>
                                <th>Bahasa Melayu</th>
                                <th class="w-44">Status</th>
                                <th class="w-44 text-right">
                                    <span class="sr-only">Actions</span>
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="phrase in phrases"
                                :key="phrase.id"
                                class="cursor-pointer hover:bg-muted/40"
                                @click="onRow($event, phrase)"
                            >
                                <td class="[overflow-wrap:anywhere]">
                                    <span class="block font-semibold">{{
                                        phrase.labelEn
                                    }}</span>
                                    <span
                                        class="block text-[12px] text-muted-foreground"
                                        >{{ phrase.kindLabel }}</span
                                    >
                                </td>
                                <td class="[overflow-wrap:anywhere]">
                                    {{ phrase.labelMs }}
                                </td>
                                <td>
                                    <span
                                        class="inline-flex rounded-full px-2 py-0.5 text-[12px] font-semibold whitespace-nowrap"
                                        :class="statusChip(phrase).tone"
                                        data-testid="status-word"
                                        >{{ statusChip(phrase).label }}</span
                                    >
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        class="min-h-9"
                                        :disabled="busy !== null"
                                        :aria-label="`Edit ${phrase.labelEn}`"
                                        @click="openEdit(phrase)"
                                        >Edit</Button
                                    >
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        class="ml-2 min-h-9"
                                        :disabled="busy !== null"
                                        :aria-label="`${phrase.active ? 'Archive' : 'Restore'} ${phrase.labelEn}`"
                                        @click="toggle(phrase)"
                                        >{{
                                            phrase.active
                                                ? 'Archive'
                                                : 'Restore'
                                        }}</Button
                                    >
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </div>
            </template>
            <div class="mt-3 [&_button]:min-h-9 max-lg:[&_button]:min-h-11">
                <CompactPagination
                    :current-page="pagination.currentPage"
                    :last-page="pagination.lastPage"
                    :total="pagination.total"
                    @change="go"
                />
            </div>
        </section>

        <Dialog
            :open="editing !== null"
            @update:open="(open) => !open && (editingId = null)"
        >
            <DialogContent
                class="max-h-[92dvh] overflow-y-auto p-5 sm:max-w-[480px]"
                :show-close-button="false"
                data-testid="edit-phrase-dialog"
            >
                <section v-if="editing" aria-labelledby="phrase-edit-title">
                    <div class="flex items-start justify-between gap-2">
                        <DialogTitle
                            id="phrase-edit-title"
                            as="h2"
                            class="text-[19px] font-bold"
                        >
                            Edit phrase
                        </DialogTitle>
                        <button
                            type="button"
                            :class="closeClass"
                            aria-label="Close"
                            @click="editingId = null"
                        >
                            ×
                        </button>
                    </div>
                    <DialogDescription
                        class="mt-1 text-sm text-muted-foreground"
                    >
                        {{ editing.kindLabel }}. A changed wording goes back to
                        a doctor for review before it is offered while typing.
                        Saved orders keep their text.
                    </DialogDescription>
                    <form class="mt-3 grid gap-4" @submit.prevent="saveEdit">
                        <label class="block text-[12px] font-semibold"
                            >English<span
                                class="text-destructive"
                                aria-hidden="true"
                            >
                                *</span
                            ><input
                                v-model="editForm.label_en"
                                required
                                :maxlength="MAX"
                                :class="inputClass"
                                class="mt-1.5" /><span
                                class="mt-1 block text-[12px] font-normal text-muted-foreground"
                                >{{ editForm.label_en.length }} /
                                {{ MAX }}</span
                            ><InputError :message="editForm.errors.label_en"
                        /></label>
                        <label class="block text-[12px] font-semibold"
                            >Bahasa Melayu<span
                                class="text-destructive"
                                aria-hidden="true"
                            >
                                *</span
                            ><input
                                v-model="editForm.label_ms"
                                required
                                :maxlength="MAX"
                                :class="inputClass"
                                class="mt-1.5" /><span
                                class="mt-1 block text-[12px] font-normal text-muted-foreground"
                                >{{ editForm.label_ms.length }} /
                                {{ MAX }}</span
                            ><InputError :message="editForm.errors.label_ms"
                        /></label>
                        <InputError :message="generalError" />
                        <p
                            v-if="editIncomplete"
                            class="text-[13px] text-muted-foreground"
                        >
                            Enter both English and Bahasa Melayu to continue.
                        </p>
                        <div class="flex flex-wrap justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                class="min-h-11 lg:min-h-9"
                                :disabled="busy !== null"
                                @click="toggle(editing)"
                                >{{
                                    editing.active ? 'Archive' : 'Restore'
                                }}</Button
                            >
                            <Button
                                type="submit"
                                class="min-h-11 lg:min-h-9"
                                :disabled="
                                    editForm.processing || editIncomplete
                                "
                                >Save</Button
                            >
                        </div>
                    </form>
                </section>
            </DialogContent>
        </Dialog>

        <Dialog :open="adding" @update:open="adding = $event">
            <DialogContent
                class="max-h-[92dvh] overflow-y-auto p-5 sm:max-w-[480px]"
                :show-close-button="false"
                data-testid="add-phrase-dialog"
            >
                <section aria-labelledby="phrase-add-title">
                    <div class="flex items-start justify-between gap-2">
                        <DialogTitle
                            id="phrase-add-title"
                            as="h2"
                            class="text-[19px] font-bold"
                        >
                            Add phrase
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
                    <DialogDescription
                        class="mt-1 text-sm text-muted-foreground"
                    >
                        Keep each wording to {{ MAX }} characters so it fits the
                        drug label.
                    </DialogDescription>
                    <form class="mt-3 grid gap-4" @submit.prevent="save">
                        <div>
                            <label
                                for="phrase-kind"
                                class="block text-[12px] font-semibold"
                                >Kind<span
                                    class="text-destructive"
                                    aria-hidden="true"
                                >
                                    *</span
                                ></label
                            >
                            <OperationalSelect
                                id="phrase-kind"
                                v-model="addForm.kind"
                                class="mt-1.5"
                                label="Kind"
                                :options="kinds"
                                trigger-class="min-h-11 lg:min-h-10"
                            />
                            <InputError :message="addForm.errors.kind" />
                        </div>
                        <label class="block text-[12px] font-semibold"
                            >English<span
                                class="text-destructive"
                                aria-hidden="true"
                            >
                                *</span
                            ><input
                                id="phrase-add-en"
                                v-model="addForm.label_en"
                                required
                                :maxlength="MAX"
                                placeholder="For example After food"
                                :class="inputClass"
                                class="mt-1.5" /><span
                                class="mt-1 block text-[12px] font-normal text-muted-foreground"
                                >{{ addForm.label_en.length }} / {{ MAX }}</span
                            ><InputError :message="addForm.errors.label_en"
                        /></label>
                        <label class="block text-[12px] font-semibold"
                            >Bahasa Melayu<span
                                class="text-destructive"
                                aria-hidden="true"
                            >
                                *</span
                            ><input
                                v-model="addForm.label_ms"
                                required
                                :maxlength="MAX"
                                placeholder="Contoh Selepas makan"
                                :class="inputClass"
                                class="mt-1.5" /><span
                                class="mt-1 block text-[12px] font-normal text-muted-foreground"
                                >{{ addForm.label_ms.length }} / {{ MAX }}</span
                            ><InputError :message="addForm.errors.label_ms"
                        /></label>
                        <InputError :message="generalError" />
                        <p
                            v-if="addIncomplete"
                            class="text-[13px] text-muted-foreground"
                        >
                            Enter both English and Bahasa Melayu to continue.
                        </p>
                        <div class="flex flex-wrap justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                class="min-h-11 lg:min-h-9"
                                :disabled="addForm.processing"
                                @click="adding = false"
                                >Cancel</Button
                            >
                            <Button
                                type="submit"
                                class="min-h-11 lg:min-h-9"
                                :disabled="addForm.processing || addIncomplete"
                                >Add phrase</Button
                            >
                        </div>
                    </form>
                </section>
            </DialogContent>
        </Dialog>
    </PageFrame>
</template>
