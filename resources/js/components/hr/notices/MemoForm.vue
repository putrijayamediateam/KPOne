<script setup lang="ts">
// Write a memo, or a memo that replaces another: the fields, and the memo beside them as staff will read it
// (HR prototype, 28 Dec 2026).
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import StaffPicker from '@/components/hr/StaffPicker.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import { ErrorState } from '@/components/ui/state';
import type {
    MemosPageProps,
    useMemosPage,
} from '@/composables/hr/useMemosPage';
import { dots, hrDate, roleRows } from '@/lib/hr-ui';

const props = defineProps<{
    options: MemosPageProps['memos']['options'];
    page: ReturnType<typeof useMemosPage>;
}>();
const {
    errors,
    failure,
    form,
    fileStatus,
    onFile,
    replaceOptions,
    audienceWords,
    peopleWords,
    peopleKnown,
    confirmPublish,
    sendForm,
} = props.page;

// While the server count loads, nothing is said about the number of people (no "checking…" text on the page).
const aboutWords = computed(() =>
    peopleKnown.value ? ` (about ${peopleWords.value})` : '',
);
const toggleBranch = (value: string) => {
    form.branches = form.branches.includes(value)
        ? form.branches.filter((b) => b !== value)
        : [...form.branches, value];
};
const textareaClass =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none aria-[invalid=true]:border-destructive';
const user = usePage().props.auth.user;
</script>

<template>
    <HrFormDialog
        :open="form.open && !confirmPublish"
        :title="form.replaces ? 'Replace a memo' : 'Write a memo'"
        :hero="{ label: 'Memo', value: form.title.trim() || 'Untitled memo' }"
        width="sm:max-w-[1040px]"
        data-test="memo-write"
        @update:open="
            (v: boolean) => !v && !confirmPublish && (form.open = false)
        "
    >
        <template #hero>
            <p
                class="mt-0.5 text-[13px] leading-5"
                role="status"
                data-test="memo-audience-count"
            >
                Who will see this:
                <span class="font-semibold"
                    >{{ audienceWords }}{{ aboutWords }}</span
                >
            </p>
        </template>
        <div class="grid items-start gap-5 lg:grid-cols-[1fr_1fr]">
            <form
                id="memo-form"
                class="flex min-w-0 flex-col gap-4"
                @submit.prevent="confirmPublish = true"
            >
                <ErrorState v-if="failure" :message="failure" />
                <div class="grid gap-1.5">
                    <Label for="memo-title">Title *</Label>
                    <Input
                        id="memo-title"
                        v-model="form.title"
                        maxlength="120"
                        aria-describedby="memo-title-help"
                        :aria-invalid="!!errors.title"
                    />
                    <p
                        id="memo-title-help"
                        class="text-xs text-muted-foreground"
                    >
                        Don't put a staff member's name, health or pay in the
                        title.
                    </p>
                    <InputError :message="errors.title" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="memo-body">Memo *</Label>
                    <textarea
                        id="memo-body"
                        v-model="form.body"
                        rows="6"
                        :maxlength="options.maxBody"
                        :class="textareaClass"
                        aria-describedby="memo-body-help"
                        :aria-invalid="errors.body ? 'true' : undefined"
                    ></textarea>
                    <p
                        id="memo-body-help"
                        class="text-xs text-muted-foreground"
                    >
                        Plain text, {{ form.body.length }} of
                        {{ options.maxBody }} characters.
                    </p>
                    <InputError :message="errors.body" />
                </div>
                <fieldset>
                    <legend class="mb-1.5 text-[13px] font-semibold">
                        Branches
                        <span class="font-normal text-muted-foreground"
                            >· none ticked = all</span
                        >
                    </legend>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="o in options.branches"
                            :key="o.value"
                            type="button"
                            class="kp-multi"
                            :aria-pressed="form.branches.includes(o.value)"
                            @click="toggleBranch(o.value)"
                        >
                            {{ o.label }}
                        </button>
                    </div>
                </fieldset>
                <div class="grid gap-1.5">
                    <p id="memo-roles-label" class="text-[13px] font-semibold">
                        Roles that must read it
                        <span class="font-normal text-muted-foreground"
                            >· none ticked = all</span
                        >
                    </p>
                    <StaffPicker
                        v-model="form.roles"
                        :staff="roleRows(options.roles)"
                        noun="roles"
                        labelledby="memo-roles-label"
                    />
                </div>
                <p
                    v-if="form.branches.length && form.roles.length"
                    class="text-xs text-muted-foreground"
                >
                    Branch and role ticked together means both must match.
                </p>
                <InputError :message="errors.audience" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid content-start gap-1.5">
                        <Label for="memo-until">Open until</Label>
                        <DateField
                            id="memo-until"
                            v-model="form.openUntil"
                            :min="options.today"
                            :aria-invalid="!!errors.open_until"
                        />
                        <InputError :message="errors.open_until" />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label id="memo-replaces-label">Replaces</Label>
                        <OperationalSelect
                            :model-value="form.replaces"
                            :options="replaceOptions"
                            label="Replaces"
                            labelledby="memo-replaces-label"
                            trigger-class="max-lg:min-h-11"
                            @update:model-value="
                                (v) => (form.replaces = String(v))
                            "
                        />
                        <InputError :message="errors.replaces" />
                    </div>
                </div>
                <div class="grid gap-1.5">
                    <Label for="memo-file">PDF file (optional)</Label>
                    <FileChooseButton
                        id="memo-file"
                        accept="application/pdf"
                        label="Choose PDF"
                        :status="fileStatus"
                        status-id="memo-file-name"
                        aria-describedby="memo-file-help"
                        @change="onFile"
                    />
                    <p
                        id="memo-file-help"
                        class="text-xs text-muted-foreground"
                    >
                        PDF only, up to {{ options.maxMb }} MB. People open it
                        before they can mark the memo as read.
                    </p>
                    <InputError :message="errors.file" />
                </div>
            </form>
            <figure
                class="min-w-0 rounded-[18px] bg-muted p-4 lg:sticky lg:top-0"
                data-test="memo-preview"
            >
                <!-- The paper stays white in dark mode, as a printed page. -->
                <div
                    class="min-h-[340px] rounded-[6px] bg-white px-6 py-7 text-[13.5px] leading-relaxed text-[#1d1d1f] shadow-card"
                >
                    <p
                        class="border-b-2 border-[#1d1d1f] pb-3 text-[17px] font-bold"
                    >
                        {{ user?.organisation?.name }}
                    </p>
                    <p
                        class="pt-4 text-[15px] font-semibold break-words"
                        :class="!form.title.trim() && 'text-[#6e6e73]'"
                    >
                        {{ form.title.trim() || 'Title' }}
                    </p>
                    <p
                        class="pt-3 break-words whitespace-pre-wrap"
                        :class="!form.body.trim() && 'text-[#6e6e73]'"
                    >
                        {{
                            form.body.trim() ||
                            'The memo appears here as you type.'
                        }}
                    </p>
                    <p class="pt-5">
                        {{ user?.name }}<br />{{ hrDate(options.today) }}
                    </p>
                </div>
                <figcaption class="pt-2.5 text-[12.5px] text-muted-foreground">
                    {{
                        dots(
                            'Live preview',
                            form.openUntil &&
                                `open until ${hrDate(form.openUntil)}`,
                            form.file && 'PDF attached',
                        )
                    }}
                </figcaption>
            </figure>
        </div>
        <template #foot>
            <Button type="button" variant="outline" @click="form.open = false"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="memo-form"
                :disabled="
                    form.processing || !form.title.trim() || !form.body.trim()
                "
                data-test="memo-save"
                >{{ form.processing ? 'Publishing…' : 'Publish memo' }}</Button
            >
        </template>
    </HrFormDialog>

    <OperationalConfirmDialog
        :open="confirmPublish"
        title="Publish this memo?"
        description="A published memo cannot be edited; to correct it you publish a new memo that replaces it."
        :hero="{
            label: 'Memo',
            value: form.title,
            detail: `To ${audienceWords}${aboutWords}`,
        }"
        confirm-label="Publish memo"
        processing-label="Publishing…"
        :processing="form.processing"
        @update:open="(v: boolean) => (confirmPublish = v)"
        @confirm="sendForm"
    />
</template>
