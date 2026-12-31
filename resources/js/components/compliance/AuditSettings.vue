<script setup lang="ts">
// HR-11c the clinic's own monthly checklist (KPJaya ships no item) and the audit settings (Director, Administrator).
// Items sit inside their section, so a section is typed once; the order on screen is the order of the audit.
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import type { AuditSettings } from './auditTypes';

type Item = { title: string; help: string; photoRequired: boolean };
type Section = { title: string; items: Item[] };

const props = defineProps<{ audit: AuditSettings; part: string }>();
const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const base = '/clinic-compliance';
const blankItem = (): Item => ({ title: '', help: '', photoRequired: false });
const group = (): Section[] => {
    const out: Section[] = [];

    props.audit.items.forEach((i) => {
        let s = out.find(
            (x) => x.title.toLowerCase() === i.section.toLowerCase(),
        );

        if (!s) {
            s = { title: i.section, items: [] };
            out.push(s);
        }

        s.items.push({
            title: i.title,
            help: i.help,
            photoRequired: i.photoRequired,
        });
    });

    return out;
};
const sections = ref<Section[]>(group());
const savingChecklist = ref(false);
const removeAt = ref<number | null>(null);
const filled = (s: number) =>
    sections.value[s].items.filter((i) => i.title.trim() || i.help.trim());
const removeSection = (s: number) => {
    // A section with typed items asks first; an empty one goes at once.
    if (filled(s).length) {
        removeAt.value = s;
    } else {
        sections.value.splice(s, 1);
    }
};
const confirmRemove = () => {
    if (removeAt.value !== null) {
        sections.value.splice(removeAt.value, 1);
    }

    removeAt.value = null;
};
const removeText = computed(() => {
    const n = removeAt.value === null ? 0 : filled(removeAt.value).length;

    return `This removes the section and its ${n} ${n === 1 ? 'item' : 'items'} from the checklist. Nothing changes until you save the checklist.`;
});
const removeHero = computed(() => {
    if (removeAt.value === null) {
        return undefined;
    }

    const n = filled(removeAt.value).length;

    return {
        label: 'Checklist section',
        value: `${n} ${n === 1 ? 'item' : 'items'}`,
        detail: sections.value[removeAt.value].title,
    };
});
const moveSection = (s: number, by: number) => {
    const to = s + by;

    if (to >= 0 && to < sections.value.length) {
        sections.value.splice(to, 0, sections.value.splice(s, 1)[0]);
    }
};
const addItem = (s: number) => sections.value[s].items.push(blankItem());
const removeItem = (s: number, n: number) =>
    sections.value[s].items.splice(n, 1);
const moveItem = (s: number, n: number, by: number) => {
    const list = sections.value[s].items;
    const to = n + by;

    if (to >= 0 && to < list.length) {
        list.splice(to, 0, list.splice(n, 1)[0]);
    }
};
const duplicate = (s: number) =>
    sections.value.some(
        (x, i) =>
            i !== s &&
            x.title.trim() !== '' &&
            x.title.trim().toLowerCase() ===
                sections.value[s].title.trim().toLowerCase(),
    );
const flat = computed(() => {
    const out: {
        section: string;
        title: string;
        help: string;
        photo_required: boolean;
    }[] = [];

    sections.value.forEach((s) =>
        s.items.forEach((i) =>
            out.push({
                section: s.title,
                title: i.title,
                help: i.help,
                photo_required: i.photoRequired,
            }),
        ),
    );

    return out;
});
// The server reports an error by the item's place in the saved list, so find the same place on screen.
const errorAt = (s: number, n: number, field: string) => {
    let index = n;

    for (let k = 0; k < s; k++) {
        index += sections.value[k].items.length;
    }

    return errors.value[`items.${index}.${field}`];
};
const canSave = computed(
    () =>
        flat.value.length > 0 &&
        !sections.value.some((_, s) => duplicate(s)) &&
        !savingChecklist.value,
);
const saveChecklist = () => {
    savingChecklist.value = true;
    router.post(
        `${base}/checklist`,
        { items: flat.value, idempotency_key: crypto.randomUUID() },
        {
            preserveScroll: true,
            onFinish: () => (savingChecklist.value = false),
        },
    );
};

// ---- Short rows; a section or an item opens in the pop-up (29 Dec 2026). Nothing is saved before Save checklist. ----
const at = ref<[number, number] | null>(null),
    editing = ref(false);
const sec = computed(() =>
    at.value ? (sections.value[at.value[0]] ?? null) : null,
);
const item = computed(() =>
    at.value && at.value[1] >= 0
        ? (sec.value?.items[at.value[1]] ?? null)
        : null,
);
const edit = (s: number, n: number) => {
    at.value = [s, n];
    editing.value = true;
};
const newItem = (s: number) => {
    addItem(s);
    edit(s, sections.value[s].items.length - 1);
};
const newSection = () => {
    sections.value.push({ title: '', items: [] });
    edit(sections.value.length - 1, -1);
};
const close = () => {
    const a = at.value;
    editing.value = false;

    if (
        a &&
        a[1] >= 0 &&
        item.value &&
        !item.value.title.trim() &&
        !item.value.help.trim()
    ) {
        removeItem(a[0], a[1]);
    } else if (
        a &&
        a[1] < 0 &&
        sec.value &&
        !sec.value.title.trim() &&
        !sec.value.items.length
    ) {
        sections.value.splice(a[0], 1);
    }
};
const shift = (by: number) => {
    const [s, n] = at.value!;

    if (n >= 0) {
        moveItem(s, n, by);
        at.value = [s, n + by];
    } else {
        moveSection(s, by);
        at.value = [s + by, -1];
    }
};
const drop = () => {
    const [s, n] = at.value!;
    editing.value = false;

    if (n >= 0) {
        removeItem(s, n);
    } else {
        removeSection(s);
    }
};
const last = computed(() =>
    at.value
        ? at.value[1] >= 0
            ? (sec.value?.items.length ?? 1) - 1
            : sections.value.length - 1
        : 0,
);
const place = computed(() =>
    at.value ? (at.value[1] >= 0 ? at.value[1] : at.value[0]) : 0,
);

const form = reactive({
    verify: props.audit.verifyDoneTasks,
    days:
        props.audit.photoRetentionDays === null
            ? ''
            : String(props.audit.photoRetentionDays),
    processing: false,
});
const seededLock = ref(props.audit.lockVersion);
const saveSettings = () => {
    form.processing = true;
    router.post(
        `${base}/audit-settings`,
        {
            verify_done_tasks: form.verify ? '1' : '0',
            photo_retention_days: form.days,
            expected_lock_version: seededLock.value,
            idempotency_key: crypto.randomUUID(),
        },
        {
            preserveScroll: true,
            onSuccess: () => (seededLock.value = props.audit.lockVersion),
            onFinish: () => (form.processing = false),
        },
    );
};
</script>

<template>
    <section class="flex flex-col gap-4" aria-label="Audit settings">
        <template v-if="part === 'checklist'">
            <Teleport defer to="#settings-actions"
                ><Button
                    variant="outline"
                    data-test="add-checklist-section"
                    @click="newSection"
                    >Add section</Button
                ><Button
                    :disabled="!canSave"
                    data-test="save-checklist"
                    @click="saveChecklist"
                    >Save checklist</Button
                ></Teleport
            >
            <ErrorState
                v-if="errors.compliance"
                :message="errors.compliance"
            /><InputError :message="errors.items" />
            <EmptyState
                v-if="!sections.length"
                title="No checklist yet."
                description="Add the first section."
            />
            <section
                v-for="(x, s) in sections"
                :key="s"
                class="rounded-2xl bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5"
                data-test="checklist-section"
            >
                <div class="mb-1 flex items-center justify-between gap-3">
                    <h2 class="text-[17px] font-semibold">
                        {{ x.title || 'Untitled section' }}
                    </h2>
                    <span class="flex gap-4"
                        ><button
                            type="button"
                            class="text-[13px] font-semibold text-link hover:underline"
                            @click="newItem(s)"
                        >
                            Add item</button
                        ><button
                            type="button"
                            class="text-[13px] font-semibold text-link hover:underline"
                            @click="edit(s, -1)"
                        >
                            Edit section
                        </button></span
                    >
                </div>
                <p
                    v-if="!x.items.length"
                    class="py-2 text-[14px] text-muted-foreground"
                >
                    No items yet.
                </p>
                <div
                    v-for="(i, n) in x.items"
                    :key="n"
                    class="flex min-h-12 items-center justify-between gap-3 border-b text-[14px] last:border-b-0"
                    data-test="checklist-item"
                >
                    <span class="min-w-0"
                        ><span class="font-medium">{{
                            i.title || 'Untitled item'
                        }}</span
                        ><span
                            v-if="i.photoRequired"
                            class="block text-[13px] text-muted-foreground"
                            >Photo required if failed</span
                        ><InputError
                            :message="
                                errorAt(s, n, 'title') ??
                                errorAt(s, n, 'help') ??
                                errorAt(s, n, 'section')
                            " /></span
                    ><Button
                        variant="outline"
                        size="sm"
                        class="rounded-full"
                        @click="edit(s, n)"
                        >Edit<span class="sr-only"> {{ i.title }}</span></Button
                    >
                </div>
            </section>
            <HrFormDialog
                v-if="sec && at"
                :open="editing"
                :title="at[1] >= 0 ? 'Checklist item' : 'Checklist section'"
                :hero="{
                    label: at[1] >= 0 ? sec.title || 'Section' : 'Section',
                    value:
                        (item ? item.title : sec.title) ||
                        (item ? 'New item' : 'New section'),
                    detail: item
                        ? item.photoRequired
                            ? 'Photo required if failed'
                            : 'No photo required'
                        : `${sec.items.length} items`,
                }"
                width="sm:max-w-[480px]"
                @update:open="(v: boolean) => !v && close()"
            >
                <form
                    id="check-form"
                    class="grid gap-4"
                    @submit.prevent="close"
                >
                    <template v-if="item"
                        ><div class="grid gap-1.5">
                            <Label for="item-title">Item *</Label
                            ><Input
                                id="item-title"
                                v-model="item.title"
                                maxlength="160"
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="item-help">Instructions</Label
                            ><Input
                                id="item-help"
                                v-model="item.help"
                                maxlength="240"
                            />
                        </div>
                        <label
                            class="flex min-h-11 items-center gap-2 text-[14px]"
                            ><input
                                v-model="item.photoRequired"
                                type="checkbox"
                                class="size-4"
                            />Photo required if failed</label
                        ></template
                    >
                    <div v-else class="grid gap-1.5">
                        <Label for="section-title">Section *</Label
                        ><Input
                            id="section-title"
                            v-model="sec.title"
                            maxlength="80"
                            :aria-invalid="duplicate(at[0])"
                        />
                        <p
                            v-if="duplicate(at[0])"
                            class="text-[13px] text-destructive"
                            role="status"
                        >
                            This section name is already used.
                        </p>
                    </div>
                </form>
                <template #more
                    ><button
                        type="button"
                        :disabled="place === 0"
                        class="disabled:opacity-40"
                        @click="shift(-1)"
                    >
                        Move up</button
                    ><button
                        type="button"
                        :disabled="place === last"
                        class="disabled:opacity-40"
                        @click="shift(1)"
                    >
                        Move down</button
                    ><button
                        type="button"
                        class="text-destructive"
                        @click="drop"
                    >
                        {{ item ? 'Remove item' : 'Remove section' }}
                    </button></template
                >
                <template #foot
                    ><Button type="submit" form="check-form" class="w-full"
                        >Done</Button
                    ></template
                >
            </HrFormDialog>
        </template>
        <OperationalConfirmDialog
            :open="removeAt !== null"
            title="Remove this section?"
            :description="removeText"
            :hero="removeHero"
            confirm-label="Remove section"
            destructive
            @update:open="
                (v: boolean) => {
                    if (!v) removeAt = null;
                }
            "
            @confirm="confirmRemove"
        />

        <form
            v-if="part === 'audit'"
            id="audit-settings"
            class="grid max-w-3xl gap-1 rounded-2xl bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5"
            @submit.prevent="saveSettings"
        >
            <label
                class="flex min-h-14 cursor-pointer items-center justify-between gap-4 border-b text-[14px]"
                ><span
                    ><span class="font-medium">Second person verification</span
                    ><span class="block text-[13px] text-muted-foreground"
                        >For completed supervisor tasks</span
                    ></span
                ><input
                    v-model="form.verify"
                    type="checkbox"
                    role="switch"
                    class="size-5"
            /></label>
            <InputError :message="errors.verify_done_tasks" />
            <div
                class="flex min-h-16 flex-wrap items-center justify-between gap-3 text-[14px]"
            >
                <span
                    ><label for="retention-days" class="font-medium"
                        >Photo retention period (days)</label
                    ><span class="block text-[13px] text-muted-foreground"
                        >Minimum {{ audit.minRetentionDays }}. Leave blank to
                        keep all photos.</span
                    ></span
                ><Input
                    id="retention-days"
                    v-model="form.days"
                    inputmode="numeric"
                    class="w-28"
                    :aria-invalid="!!errors.photo_retention_days"
                />
            </div>
            <InputError :message="errors.photo_retention_days" />
            <div class="mt-3 flex justify-end">
                <Button type="submit" :disabled="form.processing">Save</Button>
            </div>
        </form>
    </section>
</template>
