<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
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
import { OperationalSelect } from '@/components/ui/select';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';

type Phrase = {
    id: number;
    kind: string;
    kindLabel: string;
    labelEn: string;
    labelMs: string;
    /** `doctor`: typed in "Others" on a medicine order, in use at once. */
    status: 'draft' | 'approved' | 'doctor';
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
const inputClass =
    'h-10 w-full rounded-[10px] border-0 !border-[1px] border-solid !border-[#c7c7cc] !bg-white px-3 text-[14px] font-normal shadow-none dark:!border-white/20 dark:!bg-card';
</script>

<template>
    <Head title="Prescribing phrases" />
    <PageFrame width="default">
        <SettingsFrame current="phrases" />
        <Teleport defer to="#settings-actions"
            ><Button data-testid="add-phrase" @click="openAdd"
                >Add phrase</Button
            ></Teleport
        >
        <div class="flex min-w-0 flex-col gap-4">
            <p
                v-if="generalError && !adding && !editing"
                role="alert"
                class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
            >
                {{ generalError }}
            </p>
            <div class="flex flex-wrap items-center gap-3">
                <OperationalTabs
                    :model-value="status"
                    :tabs="statusTabs"
                    label="Status"
                    variant="pill"
                    class="w-fit max-w-full"
                    @update:model-value="(v) => go(1, { status: v })"
                />
                <div class="w-full sm:w-44">
                    <OperationalSelect
                        :model-value="kind"
                        label="Phrase kind"
                        :options="kindTabs"
                        trigger-class="min-h-11 lg:min-h-10"
                        @update:model-value="(v) => go(1, { kind: String(v) })"
                    />
                </div>
                <form
                    class="relative w-full min-w-0 sm:ml-auto sm:w-72"
                    role="search"
                    @submit.prevent="go()"
                >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    /><input
                        id="phrase-search"
                        v-model="search"
                        type="search"
                        maxlength="200"
                        :aria-label="'Search phrases'"
                        :placeholder="'English or Bahasa Melayu'"
                        class="h-11 w-full rounded-[10px] border border-input bg-card pr-3 pl-9 text-[14px] outline-none focus:border-ring focus:ring-2 focus:ring-ring/20 lg:h-10"
                    />
                </form>
            </div>
            <section
                class="min-w-0 rounded-2xl bg-card p-3 shadow-card sm:p-4 dark:ring-1 dark:ring-white/5"
                aria-label="Prescribing phrases"
            >
                <p
                    v-if="!phrases.length"
                    class="py-8 text-center text-[14px] text-muted-foreground"
                >
                    {{ emptyTitle }}
                </p>
                <table v-else class="w-full text-left text-[14px]">
                    <thead>
                        <tr
                            class="border-b text-[13px] text-muted-foreground [&_th]:px-2 [&_th]:py-2.5 [&_th]:font-medium"
                        >
                            <th>Phrase</th>
                            <th class="max-md:hidden">Bahasa Melayu</th>
                            <th class="max-md:hidden">Kind</th>
                            <th>Status</th>
                            <th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="phrase in phrases"
                            :key="phrase.id"
                            data-testid="phrase-row"
                            class="cursor-pointer border-b last:border-b-0 hover:bg-muted/60 [&_td]:px-2 [&_td]:py-3"
                            @click="onRow($event, phrase)"
                        >
                            <td>
                                <span class="font-semibold">{{
                                    phrase.labelEn
                                }}</span
                                ><span
                                    class="block text-[13px] text-muted-foreground md:hidden"
                                    >{{ phrase.labelMs }} ·
                                    {{ phrase.kindLabel }}</span
                                >
                            </td>
                            <td class="max-md:hidden">{{ phrase.labelMs }}</td>
                            <td class="max-md:hidden">
                                {{ phrase.kindLabel }}
                            </td>
                            <td>
                                <StatusBadge
                                    :status="phrase.status"
                                    :label="
                                        !phrase.active
                                            ? 'Archived'
                                            : phrase.status === 'draft'
                                              ? 'Pending review'
                                              : phrase.status === 'doctor'
                                                ? 'Added by doctor'
                                                : 'Active'
                                    "
                                    :tone="
                                        !phrase.active
                                            ? 'neutral'
                                            : phrase.status === 'draft'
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
                                    @click="openEdit(phrase)"
                                    >Edit<span class="sr-only">
                                        {{ phrase.labelEn }}</span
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
        <Dialog
            :open="editing !== null"
            @update:open="(open) => !open && (editingId = null)"
        >
            <DialogContent
                class="confirm-card form-card sm:max-w-[480px]"
                v-if="editing"
                data-testid="edit-phrase-dialog"
            >
                <DialogTitle>Edit phrase</DialogTitle>
                <ConfirmHero
                    :label="editing.kindLabel"
                    :value="editing.labelEn"
                    detail="Goes back to a doctor for review"
                />
                <form @submit.prevent="saveEdit">
                    <div class="form-panel">
                        <DialogDescription
                            >{{ editing.kindLabel }}. A changed wording goes
                            back to a doctor for review before it is offered
                            while typing. Saved orders keep their
                            text.</DialogDescription
                        ><label class="block text-[12px] font-semibold"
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
                        <div class="form-more">
                            <Button
                                type="button"
                                variant="outline"
                                :class="
                                    editing.active ? 'text-destructive' : ''
                                "
                                :disabled="busy !== null"
                                @click="toggle(editing)"
                                >{{
                                    editing.active ? 'Archive' : 'Restore'
                                }}</Button
                            >
                        </div>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="editingId = null"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="editForm.processing || editIncomplete"
                            >Save</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>

        <Dialog :open="adding" @update:open="adding = $event">
            <DialogContent
                class="confirm-card form-card sm:max-w-[480px]"
                data-testid="add-phrase-dialog"
            >
                <DialogTitle>Add phrase</DialogTitle>
                <ConfirmHero
                    label="Prescribing phrase"
                    value="New phrase"
                    detail="Keep it short so it fits the drug label"
                />
                <form @submit.prevent="save">
                    <div class="form-panel">
                        <DialogDescription
                            >Keep each wording to {{ MAX }} characters so it
                            fits the drug label.</DialogDescription
                        >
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
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="addForm.processing"
                            @click="adding = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="addForm.processing || addIncomplete"
                            >Add phrase</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>
    </PageFrame>
</template>
