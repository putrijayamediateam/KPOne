<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import ClinicSettingsTabs from '@/components/settings/ClinicSettingsTabs.vue';
import { Button } from '@/components/ui/button';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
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

// Page review (owner pick C, 9 Dec 2026): kinds on the left, the list in the middle and one form on the right.
// The side panel shows the phrase you clicked, or Add phrase. Below 1280 px Add opens from its button.
const adding = ref(false);
const editingId = ref<number | null>(null);
const editing = computed(
    () => props.phrases.find((phrase) => phrase.id === editingId.value) ?? null,
);
const bringIntoView = async (id: string) => {
    // Below 1280 px the side panel sits under the list, so bring it into view.
    if (window.matchMedia('(max-width: 1279px)').matches) {
        await nextTick();
        document.getElementById(id)?.scrollIntoView({ block: 'start' });
    }
};
const openAdd = async () => {
    addForm.reset();
    addForm.clearErrors();
    addForm.expected_branch_id = props.branchId;
    addForm.idempotency_key = crypto.randomUUID();
    editingId.value = null;
    adding.value = true;
    await nextTick();
    document.getElementById('phrase-add-en')?.focus();
    await bringIntoView('phrase-add-title');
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
const openEdit = async (phrase: Phrase) => {
    editingId.value = phrase.id;
    fillEdit(phrase);
    await bringIntoView('phrase-edit-title');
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

    void openEdit(phrase);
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
const cardClass =
    'min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';
const inputClass =
    'h-11 rounded-[10px] border border-input bg-field-fill px-3 font-normal lg:h-9';
</script>

<template>
    <Head title="Prescribing phrases" />
    <PageFrame>
        <PageHeader
            title="Prescribing phrases"
            description="Standard wording for frequency, instruction, precaution and duration, in English and Bahasa Melayu."
        >
            <template #back>
                <BackLink href="/clinic-management" label="Clinic Management" />
            </template>
        </PageHeader>
        <ClinicSettingsTabs current="phrases" />
        <div
            class="grid min-w-0 items-start gap-4 lg:grid-cols-[240px_minmax(0,1fr)] xl:grid-cols-[240px_minmax(0,1fr)_320px]"
        >
            <nav
                aria-label="Phrase kinds"
                class="flex min-w-0 [scrollbar-width:none] gap-1 overflow-x-auto rounded-2xl bg-card p-2 shadow-card lg:col-start-1 lg:row-span-2 lg:row-start-1 lg:flex-col lg:overflow-visible lg:p-3 dark:ring-1 dark:ring-white/5"
            >
                <button
                    v-for="item in kindTabs"
                    :key="item.value"
                    type="button"
                    :aria-current="kind === item.value ? 'true' : undefined"
                    :class="[
                        'flex min-h-11 shrink-0 items-center rounded-[10px] px-3 text-left text-sm whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10',
                        kind === item.value
                            ? 'bg-primary/10 font-semibold text-link'
                            : 'text-foreground hover:bg-muted',
                    ]"
                    @click="go(1, { kind: item.value })"
                >
                    {{ item.label }}
                </button>
            </nav>

            <div
                class="flex min-w-0 flex-col gap-4 lg:col-start-2 lg:row-start-1"
            >
                <div
                    class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                    data-test="phrases-top-card"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <p class="text-[17px] font-semibold">
                            <span class="tabular-nums">{{
                                pagination.total
                            }}</span>
                            {{ pagination.total === 1 ? 'phrase' : 'phrases' }}
                        </p>
                        <Button class="min-h-11 lg:min-h-9" @click="openAdd"
                            >Add phrase</Button
                        >
                    </div>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Up to {{ MAX }} characters each, so it fits the drug
                        label. A doctor reviews each phrase before it is offered
                        while typing. Saved orders keep their own text.
                    </p>
                </div>

                <section :class="cardClass" class="space-y-4">
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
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
                        <form
                            class="flex min-w-0 items-center gap-2"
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
                                class="h-11 w-full min-w-0 rounded-[10px] border border-input bg-field-fill px-3 text-sm md:w-60 lg:h-9"
                            /><Button
                                type="submit"
                                variant="outline"
                                class="min-h-11 lg:min-h-9"
                                >Search</Button
                            >
                        </form>
                    </div>
                    <p
                        v-if="generalError"
                        role="alert"
                        class="rounded border border-destructive p-3 text-sm text-destructive"
                    >
                        {{ generalError }}
                    </p>
                    <EmptyState
                        v-if="phrases.length === 0"
                        :title="emptyTitle"
                    />
                    <template v-else>
                        <ul
                            class="grid gap-3 md:hidden"
                            aria-label="Prescribing phrases"
                        >
                            <li
                                v-for="phrase in phrases"
                                :key="phrase.id"
                                class="grid cursor-pointer gap-2 rounded-xl border bg-card p-4"
                                :class="editingId === phrase.id && 'row-chosen'"
                                data-testid="phrase-row"
                                @click="onRow($event, phrase)"
                            >
                                <p class="text-[13px] text-muted-foreground">
                                    {{ phrase.kindLabel }}
                                </p>
                                <div class="min-w-0">
                                    <p
                                        class="text-sm break-words"
                                        :class="
                                            editingId === phrase.id
                                                ? 'font-semibold'
                                                : 'font-medium'
                                        "
                                    >
                                        {{ phrase.labelEn }}
                                    </p>
                                    <p class="text-sm break-words">
                                        {{ phrase.labelMs }}
                                    </p>
                                    <p
                                        v-if="phrase.status === 'draft'"
                                        class="mt-1 inline-flex items-center gap-1.5 text-[13px] text-muted-foreground"
                                    >
                                        <span
                                            class="size-1.5 rounded-full bg-muted-foreground"
                                            aria-hidden="true"
                                        />Waiting for doctor review
                                    </p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        class="min-h-9 max-lg:min-h-11"
                                        :disabled="busy !== null"
                                        :aria-label="`Edit ${phrase.labelEn}`"
                                        @click="openEdit(phrase)"
                                        >Edit</Button
                                    >
                                    <button
                                        type="button"
                                        role="switch"
                                        :aria-checked="phrase.active"
                                        :aria-label="`${phrase.active ? 'Archive' : 'Restore'} ${phrase.labelEn}`"
                                        :disabled="busy !== null"
                                        class="inline-flex min-h-11 w-11 shrink-0 items-center rounded-full outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:opacity-50 lg:min-h-9"
                                        @click="toggle(phrase)"
                                    >
                                        <span
                                            aria-hidden="true"
                                            :class="[
                                                'pointer-events-none relative inline-flex h-6.5 w-11 items-center rounded-full ring-1 ring-border transition-colors motion-reduce:transition-none',
                                                phrase.active
                                                    ? 'bg-success'
                                                    : 'bg-muted-foreground/40',
                                            ]"
                                        >
                                            <span
                                                :class="[
                                                    'size-5.5 rounded-full bg-background shadow-sm transition-transform motion-reduce:transition-none',
                                                    phrase.active
                                                        ? 'translate-x-5'
                                                        : 'translate-x-0.5',
                                                ]"
                                            />
                                        </span>
                                    </button>
                                    <span
                                        class="text-sm"
                                        data-testid="status-word"
                                        >{{
                                            phrase.active
                                                ? 'Active'
                                                : 'Archived'
                                        }}</span
                                    >
                                </div>
                            </li>
                        </ul>
                        <div class="hidden min-w-0 md:block">
                            <OperationalTable
                                label="Prescribing phrases"
                                class="[&_table]:table-fixed"
                                :columns="4"
                                min-width="0"
                            >
                                <template #head>
                                    <tr>
                                        <th>English</th>
                                        <th>Bahasa Melayu</th>
                                        <th class="w-32">Status</th>
                                        <th class="w-20 text-right">Actions</th>
                                    </tr>
                                </template>
                                <template #body>
                                    <tr
                                        v-for="phrase in phrases"
                                        :key="phrase.id"
                                        class="cursor-pointer"
                                        :class="
                                            editingId === phrase.id
                                                ? 'row-chosen'
                                                : 'hover:bg-muted/40'
                                        "
                                        @click="onRow($event, phrase)"
                                    >
                                        <td class="[overflow-wrap:anywhere]">
                                            <span
                                                class="block text-[13px] text-muted-foreground"
                                                >{{ phrase.kindLabel }}</span
                                            >
                                            <span
                                                :class="
                                                    editingId === phrase.id
                                                        ? 'font-semibold'
                                                        : 'font-medium'
                                                "
                                                >{{ phrase.labelEn }}</span
                                            >
                                            <span
                                                v-if="phrase.status === 'draft'"
                                                class="mt-0.5 flex items-center gap-1.5 text-[13px] text-muted-foreground"
                                                ><span
                                                    class="size-1.5 rounded-full bg-muted-foreground"
                                                    aria-hidden="true"
                                                />Waiting for doctor
                                                review</span
                                            >
                                        </td>
                                        <td class="[overflow-wrap:anywhere]">
                                            {{ phrase.labelMs }}
                                        </td>
                                        <td>
                                            <div
                                                class="flex items-center gap-3"
                                            >
                                                <button
                                                    type="button"
                                                    role="switch"
                                                    :aria-checked="
                                                        phrase.active
                                                    "
                                                    :aria-label="`${phrase.active ? 'Archive' : 'Restore'} ${phrase.labelEn}`"
                                                    :disabled="busy !== null"
                                                    class="inline-flex min-h-9 w-11 shrink-0 items-center rounded-full outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:opacity-50"
                                                    @click="toggle(phrase)"
                                                >
                                                    <span
                                                        aria-hidden="true"
                                                        :class="[
                                                            'pointer-events-none relative inline-flex h-6.5 w-11 items-center rounded-full ring-1 ring-border transition-colors motion-reduce:transition-none',
                                                            phrase.active
                                                                ? 'bg-success'
                                                                : 'bg-muted-foreground/40',
                                                        ]"
                                                    >
                                                        <span
                                                            :class="[
                                                                'size-5.5 rounded-full bg-background shadow-sm transition-transform motion-reduce:transition-none',
                                                                phrase.active
                                                                    ? 'translate-x-5'
                                                                    : 'translate-x-0.5',
                                                            ]"
                                                        />
                                                    </span>
                                                </button>
                                                <span
                                                    class="text-sm"
                                                    data-testid="status-word"
                                                    >{{
                                                        phrase.active
                                                            ? 'Active'
                                                            : 'Archived'
                                                    }}</span
                                                >
                                            </div>
                                        </td>
                                        <td class="text-right">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                class="min-h-9"
                                                :disabled="busy !== null"
                                                :aria-label="`Edit ${phrase.labelEn}`"
                                                @click="openEdit(phrase)"
                                                >Edit</Button
                                            >
                                        </td>
                                    </tr>
                                </template>
                            </OperationalTable>
                        </div>
                    </template>
                    <div class="[&_button]:min-h-9 max-lg:[&_button]:min-h-11">
                        <CompactPagination
                            :current-page="pagination.currentPage"
                            :last-page="pagination.lastPage"
                            :total="pagination.total"
                            @change="go"
                        />
                    </div>
                </section>
            </div>

            <aside class="min-w-0 lg:col-start-2 xl:col-start-3 xl:row-start-1">
                <section
                    v-if="editing"
                    :class="cardClass"
                    aria-labelledby="phrase-edit-title"
                >
                    <div class="flex items-start justify-between gap-2">
                        <h2
                            id="phrase-edit-title"
                            class="text-[17px] font-semibold [overflow-wrap:anywhere]"
                        >
                            Edit phrase
                        </h2>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="-mt-1 -mr-2 size-11 shrink-0 lg:size-9"
                            aria-label="Close and show Add phrase"
                            @click="editingId = null"
                        >
                            <X class="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ editing.kindLabel }}. A changed wording goes back to
                        a doctor for review before it is offered while typing.
                        Saved orders keep their text.
                    </p>
                    <form class="mt-3 grid gap-4" @submit.prevent="saveEdit">
                        <label class="grid gap-2 text-sm font-medium"
                            ><span
                                >English<span
                                    class="text-destructive"
                                    aria-hidden="true"
                                >
                                    *</span
                                ></span
                            ><input
                                v-model="editForm.label_en"
                                required
                                :maxlength="MAX"
                                :class="inputClass" /><span
                                class="text-[13px] font-normal text-muted-foreground"
                                >{{ editForm.label_en.length }} /
                                {{ MAX }}</span
                            ><InputError :message="editForm.errors.label_en"
                        /></label>
                        <label class="grid gap-2 text-sm font-medium"
                            ><span
                                >Bahasa Melayu<span
                                    class="text-destructive"
                                    aria-hidden="true"
                                >
                                    *</span
                                ></span
                            ><input
                                v-model="editForm.label_ms"
                                required
                                :maxlength="MAX"
                                :class="inputClass" /><span
                                class="text-[13px] font-normal text-muted-foreground"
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
                        <div class="flex flex-wrap gap-2">
                            <Button
                                type="submit"
                                class="min-h-11 lg:min-h-9"
                                :disabled="
                                    editForm.processing || editIncomplete
                                "
                                >Save</Button
                            >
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
                        </div>
                    </form>
                </section>
                <section
                    v-else
                    :class="[cardClass, adding ? '' : 'hidden xl:block']"
                    aria-labelledby="phrase-add-title"
                >
                    <h2 id="phrase-add-title" class="text-[17px] font-semibold">
                        Add phrase
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Keep each wording to {{ MAX }} characters so it fits the
                        drug label.
                    </p>
                    <form class="mt-3 grid gap-4" @submit.prevent="save">
                        <div class="grid gap-2">
                            <label for="phrase-kind" class="text-sm font-medium"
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
                                label="Kind"
                                :options="kinds"
                                trigger-class="min-h-11 lg:min-h-9"
                            />
                            <InputError :message="addForm.errors.kind" />
                        </div>
                        <label class="grid gap-2 text-sm font-medium"
                            ><span
                                >English<span
                                    class="text-destructive"
                                    aria-hidden="true"
                                >
                                    *</span
                                ></span
                            ><input
                                id="phrase-add-en"
                                v-model="addForm.label_en"
                                required
                                :maxlength="MAX"
                                placeholder="For example After food"
                                :class="inputClass" /><span
                                class="text-[13px] font-normal text-muted-foreground"
                                >{{ addForm.label_en.length }} / {{ MAX }}</span
                            ><InputError :message="addForm.errors.label_en"
                        /></label>
                        <label class="grid gap-2 text-sm font-medium"
                            ><span
                                >Bahasa Melayu<span
                                    class="text-destructive"
                                    aria-hidden="true"
                                >
                                    *</span
                                ></span
                            ><input
                                v-model="addForm.label_ms"
                                required
                                :maxlength="MAX"
                                placeholder="Contoh Selepas makan"
                                :class="inputClass" /><span
                                class="text-[13px] font-normal text-muted-foreground"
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
                        <div class="flex flex-wrap gap-2">
                            <Button
                                type="submit"
                                class="min-h-11 lg:min-h-9"
                                :disabled="addForm.processing || addIncomplete"
                                >Add phrase</Button
                            >
                            <Button
                                v-if="adding"
                                type="button"
                                variant="ghost"
                                class="min-h-11 lg:min-h-9 xl:hidden"
                                :disabled="addForm.processing"
                                @click="adding = false"
                                >Cancel</Button
                            >
                        </div>
                    </form>
                </section>
            </aside>
        </div>
    </PageFrame>
</template>
