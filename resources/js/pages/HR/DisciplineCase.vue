<script setup lang="ts">
// HR-10c one restricted discipline case, as the pop-up on /hr/discipline and at its own address /hr/discipline/{id}.
// Opening it is recorded before anything is shown. Entries are added, never edited; one outcome closes the case. KPJaya
// never ends employment or changes an account. One job at a time (owner pick A, 29 Dec 2026).
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import ConductHead from '@/components/hr/conduct/ConductHead.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import { ErrorState } from '@/components/ui/state';
import { useDisciplineCasePage } from '@/composables/hr/useDisciplineCasePage';
import type { DisciplineCasePageProps } from '@/composables/hr/useDisciplineCasePage';
import { dots, HR_LINK, HR_ROW } from '@/lib/hr-ui';

const props = defineProps<DisciplineCasePageProps & { inList?: boolean }>();
const {
    errors,
    failure,
    leave,
    isOpen,
    base,
    size,
    textareaClass,
    note,
    addNote,
    reply,
    addReply,
    link,
    linkLetter,
    letter,
    templates,
    startLetter,
    previewLetter,
    issueLetter,
    chooser,
    upload,
    addFile,
    outcome,
    chosen,
    closeBlocked,
    blockedShown,
    close,
} = useDisciplineCasePage(props);

const part = ref('case');
const parts = computed(() => [
    { value: 'case', label: 'Case' },
    {
        value: 'timeline',
        label: 'Timeline',
        count: props.case.timeline.length,
    },
    ...(isOpen.value ? [{ value: 'add', label: 'Add a record' }] : []),
]);
const letterName = (type: string) =>
    type === 'warning' ? 'warning letter' : 'show-cause letter';
const canIssue = (type: string) =>
    props.case.letterTemplates.some((t) => t.type === type);
/** What can be added to an open case: one row and one button each. */
const records = computed(() => [
    {
        name: 'Show-cause letter',
        sub: canIssue('show_cause')
            ? 'Issued and added to the timeline in one step'
            : 'Enter a show-cause template in HR Policies first',
        button: 'Issue',
        off: !canIssue('show_cause'),
        run: () => startLetter('show_cause'),
        link: props.case.showCauseLetters.length > 0,
    },
    {
        name: 'Warning letter',
        sub: canIssue('warning')
            ? 'Selected later when the outcome is recorded'
            : 'Enter a warning template in HR Policies first',
        button: 'Issue',
        off: !canIssue('warning'),
        run: () => startLetter('warning'),
    },
    {
        name: "Staff member's reply",
        sub: 'The reply as received, and its date',
        button: 'Record',
        run: () => (reply.open = true),
    },
    {
        name: 'Note',
        sub: 'For HR and the Director only',
        button: 'Add',
        run: () => (note.open = true),
    },
    {
        name: 'File',
        sub: `${props.case.fileCount} of ${props.case.limits.files} files used`,
        button: 'Add',
        off: props.case.fileCount >= props.case.limits.files,
        run: () => (upload.open = true),
    },
]);
// One pop-up at a time: the case steps aside for the form it opens.
const anyOpen = computed(
    () =>
        note.open ||
        reply.open ||
        link.open ||
        letter.open ||
        upload.open ||
        outcome.open,
);
const formHero = computed(() => ({
    label: 'Disciplinary case',
    value: props.case.person,
    detail: `Incident on ${props.case.incidentOn}`,
}));
// Adding something shows it: the pop-up comes back on the timeline.
const added = () => (part.value = 'timeline');
const startOutcome = () => {
    Object.assign(outcome, { code: '', letter: '', note: '', open: true });
    blockedShown.value = false;
};
const H3 = 'text-[14.5px] font-semibold';
</script>

<template>
    <template v-if="!inList">
        <Head title="Disciplinary case" />
        <ConductHead title="Discipline" current="discipline"
            >Restricted to the Director and the HR Manager.</ConductHead
        >
    </template>
    <HrFormDialog
        :open="!anyOpen"
        title="Disciplinary case"
        :hero="{
            label: `Incident on ${props.case.incidentOn}`,
            value: props.case.person,
            detail: `Opened by ${props.case.openedBy} on ${props.case.openedOn}`,
        }"
        width="sm:max-w-[680px]"
        data-test="case-dialog"
        @update:open="(v: boolean) => !v && !anyOpen && leave()"
    >
        <template #hero>
            <p class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1">
                <span
                    class="rounded-full bg-white/20 px-2.5 py-0.5 text-[12.5px] font-semibold"
                    >{{ isOpen ? 'Open' : 'Closed' }}</span
                >
                <span class="text-[12.5px] text-white/85"
                    >Restricted. Every view of this case and its files is
                    recorded.</span
                >
            </p>
        </template>
        <template #top>
            <ErrorState v-if="failure" :message="failure" />
            <PolicyTabs
                v-model="part"
                :options="parts"
                label="Disciplinary case"
                remember="hr-case-part"
                class="!w-full [&>button]:flex-1 [&>button]:justify-center"
                data-test="case-parts"
            />
        </template>

        <div v-if="part === 'case'" class="flex flex-col gap-4">
            <section
                aria-labelledby="allegation-title"
                data-test="case-allegation"
            >
                <h3 id="allegation-title" :class="H3">Allegation</h3>
                <p class="mt-1 text-[14px] break-words whitespace-pre-wrap">
                    {{ props.case.allegation ?? 'This text cannot be read.' }}
                </p>
            </section>
            <section
                v-if="props.case.warningLetters.length && isOpen"
                aria-labelledby="warnings-title"
                class="border-t border-border/60 pt-3"
                data-test="case-warning-letters"
            >
                <h3 id="warnings-title" :class="H3">Warning letters issued</h3>
                <p
                    v-for="l in props.case.warningLetters"
                    :key="l.id"
                    class="flex flex-wrap items-center gap-x-3 text-[13px] text-muted-foreground"
                >
                    <Link :href="`/hr/letters/${l.id}`" :class="HR_LINK.blue">{{
                        l.reference
                    }}</Link>
                    Issued {{ l.issuedOn }}
                </p>
            </section>
            <section
                v-if="props.case.outcome"
                aria-labelledby="outcome-title"
                class="border-t border-border/60 pt-3"
                data-test="case-outcome"
            >
                <!-- prettier-ignore -->
                <h3 id="outcome-title" :class="H3">Decision</h3>
                <p class="mt-1 text-[17px] font-semibold">
                    {{ props.case.outcome.label }}
                </p>
                <p v-if="props.case.outcome.letter">
                    <Link
                        :href="`/hr/letters/${props.case.outcome.letter.id}`"
                        :class="HR_LINK.blue"
                        >Letter {{ props.case.outcome.letter.reference }}</Link
                    >
                </p>
                <p
                    v-if="props.case.outcome.note"
                    class="text-[14px] break-words whitespace-pre-wrap"
                >
                    {{ props.case.outcome.note }}
                </p>
                <p class="text-[13px] text-muted-foreground">
                    By {{ props.case.outcome.by }} on
                    {{ props.case.outcome.on }}. KPJaya changed no account and
                    ended no employment.
                </p>
            </section>
        </div>
        <ol
            v-else-if="part === 'timeline'"
            class="divide-y divide-border/60"
            aria-label="Timeline"
            data-test="case-timeline"
        >
            <li
                v-for="(e, i) in props.case.timeline"
                :key="i"
                class="flex flex-wrap gap-x-4 gap-y-0.5 py-2.5 first:pt-0"
            >
                <div class="min-w-0 flex-1 basis-64">
                    <p class="text-[14px] font-semibold">
                        {{ e.label
                        }}<span
                            v-if="e.occurredOn"
                            class="font-normal text-muted-foreground"
                        >
                            · received {{ e.occurredOn }}</span
                        >
                    </p>
                    <p
                        v-if="e.body"
                        class="text-[14px] break-words whitespace-pre-wrap"
                    >
                        {{ e.body }}
                    </p>
                    <p v-if="e.letter && e.kind === 'show_cause'">
                        <Link
                            :href="`/hr/letters/${e.letter.id}`"
                            :class="HR_LINK.blue"
                            >{{ e.letter.reference }}</Link
                        ><span
                            v-if="e.letter.void"
                            class="text-[13px] text-muted-foreground"
                        >
                            (void)</span
                        >
                    </p>
                    <p v-if="e.file">
                        <a
                            :href="`${base}/files/${e.file.id}`"
                            target="_blank"
                            rel="noopener"
                            :class="HR_LINK.blue"
                            >Open
                            {{ e.file.kind === 'pdf' ? 'PDF' : 'photo' }} ({{
                                size(e.file.bytes)
                            }})</a
                        >
                    </p>
                </div>
                <p class="text-[12.5px] text-muted-foreground">
                    {{ dots(e.by, e.on) }}
                </p>
            </li>
        </ol>
        <template v-if="isOpen">
            <ul v-if="part === 'add'" data-test="case-add">
                <li
                    v-for="row in records"
                    :key="row.name"
                    class="flex items-center gap-3 border-t border-border/60 py-2.5 first:border-t-0 first:pt-0"
                >
                    <div class="min-w-0 flex-1">
                        <p class="text-[14px] font-semibold">{{ row.name }}</p>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{ row.sub }}
                        </p>
                        <button
                            v-if="row.link"
                            type="button"
                            :class="HR_LINK.blue"
                            data-test="case-link-letter"
                            @click="link.open = true"
                        >
                            Link a letter already issued
                        </button>
                    </div>
                    <Button
                        variant="outline"
                        :class="HR_ROW"
                        :disabled="row.off"
                        :aria-label="`${row.button}: ${row.name}`"
                        @click="row.run"
                        >{{ row.button }}</Button
                    >
                </li>
            </ul>
        </template>

        <template #foot>
            <Button variant="outline" @click="leave">Close</Button>
            <Button
                v-if="isOpen"
                variant="destructive"
                data-test="case-close"
                @click="startOutcome"
                >Record outcome</Button
            >
        </template>
    </HrFormDialog>

    <!-- Add a note -->
    <HrFormDialog
        v-model:open="note.open"
        title="Add a note"
        :hero="formHero"
        width="sm:max-w-[520px]"
        data-test="case-note-dialog"
    >
        <form
            id="case-note-form"
            class="grid gap-1.5"
            @submit.prevent="addNote(added)"
        >
            <ErrorState v-if="failure" :message="failure" />
            <Label for="case-note">Note *</Label>
            <textarea
                id="case-note"
                v-model="note.text"
                rows="4"
                :maxlength="props.case.limits.note"
                :class="textareaClass"
                :aria-invalid="errors.note ? 'true' : undefined"
            ></textarea>
            <InputError :message="errors.note" />
            <p
                v-if="!note.text.trim()"
                class="text-[13px] text-muted-foreground"
            >
                Write the note first.
            </p>
        </form>
        <template #foot>
            <Button variant="outline" @click="note.open = false">Cancel</Button>
            <Button
                type="submit"
                form="case-note-form"
                :disabled="note.processing || !note.text.trim()"
                data-test="case-add-note"
                >{{ note.processing ? 'Saving…' : 'Add note' }}</Button
            >
        </template>
    </HrFormDialog>

    <!-- Record the staff member's reply -->
    <HrFormDialog
        v-model:open="reply.open"
        title="Record the staff member's reply"
        :hero="formHero"
        width="sm:max-w-[560px]"
        data-test="case-reply-dialog"
    >
        <form
            id="case-reply-form"
            class="flex flex-col gap-4"
            @submit.prevent="addReply(added)"
        >
            <ErrorState v-if="failure" :message="failure" />
            <div class="grid gap-1.5">
                <Label for="case-reply">Reply, as received *</Label>
                <textarea
                    id="case-reply"
                    v-model="reply.text"
                    rows="5"
                    :maxlength="props.case.limits.reply"
                    :class="textareaClass"
                    :aria-invalid="errors.reply ? 'true' : undefined"
                ></textarea>
                <InputError :message="errors.reply" />
            </div>
            <div class="grid gap-1.5 sm:w-1/2">
                <Label for="case-reply-on">Date received *</Label>
                <DateField
                    id="case-reply-on"
                    v-model="reply.receivedOn"
                    :max="props.case.today"
                    :aria-invalid="!!errors.received_on"
                />
                <InputError :message="errors.received_on" />
            </div>
            <p
                v-if="!reply.text.trim()"
                class="text-[13px] text-muted-foreground"
            >
                Type the reply first.
            </p>
        </form>
        <template #foot>
            <Button variant="outline" @click="reply.open = false"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="case-reply-form"
                :disabled="reply.processing || !reply.text.trim()"
                >{{ reply.processing ? 'Saving…' : 'Record reply' }}</Button
            >
        </template>
    </HrFormDialog>

    <!-- Link a show-cause letter already issued -->
    <HrFormDialog
        v-model:open="link.open"
        title="Link a show-cause letter"
        :hero="formHero"
        width="sm:max-w-[520px]"
        data-test="case-link-dialog"
    >
        <form
            id="case-link-form"
            class="grid gap-1.5"
            @submit.prevent="linkLetter(added)"
        >
            <ErrorState v-if="failure" :message="failure" />
            <Label id="link-letter-label">Show-cause letter *</Label>
            <OperationalSelect
                :model-value="link.letter"
                :options="
                    props.case.showCauseLetters.map((l) => ({
                        value: l.id,
                        label: `${l.reference}, issued ${l.issuedOn}`,
                    }))
                "
                label="Show-cause letter"
                labelledby="link-letter-label"
                placeholder="Select a letter"
                trigger-class="max-lg:min-h-11"
                @update:model-value="(v) => (link.letter = String(v))"
            />
            <InputError :message="errors.letter_id" />
        </form>
        <template #foot>
            <Button variant="outline" @click="link.open = false">Cancel</Button>
            <Button
                type="submit"
                form="case-link-form"
                :disabled="link.processing || !link.letter"
                >Link letter</Button
            >
        </template>
    </HrFormDialog>

    <!-- Issue a show-cause or warning letter from the case (owner, 28 Dec 2026) -->
    <HrFormDialog
        v-model:open="letter.open"
        :title="`Issue a ${letterName(letter.type)}`"
        description="Check the preview, then issue. The letter gets the next number and cannot be edited."
        :hero="formHero"
        width="sm:max-w-[680px]"
        data-test="case-letter-dialog"
    >
        <form
            id="case-letter-form"
            class="flex flex-col gap-4"
            @submit.prevent="
                letter.text === null ? previewLetter() : issueLetter(added)
            "
        >
            <ErrorState
                v-if="failure || letter.error"
                :message="failure ?? letter.error"
            />
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid content-start gap-1.5">
                    <Label id="case-letter-template-label">Template *</Label>
                    <OperationalSelect
                        v-model="letter.template"
                        :options="
                            templates.map((t) => ({
                                value: t.id,
                                label:
                                    letter.language === 'bm'
                                        ? t.titleBm
                                        : t.title,
                            }))
                        "
                        label="Template"
                        labelledby="case-letter-template-label"
                        trigger-class="max-lg:min-h-11"
                    />
                    <InputError :message="errors.template_id" />
                </div>
                <div class="grid content-start gap-1.5">
                    <Label>Language *</Label>
                    <PolicyTabs
                        v-model="letter.language"
                        :options="[
                            { value: 'en', label: 'English' },
                            { value: 'bm', label: 'Bahasa Melayu' },
                        ]"
                        label="Language"
                        remember="hr-case-letter-language"
                    />
                </div>
            </div>
            <div class="grid gap-1.5">
                <Label for="case-letter-details"
                    >Paragraph for this letter</Label
                >
                <textarea
                    id="case-letter-details"
                    v-model="letter.details"
                    rows="4"
                    maxlength="2000"
                    :class="textareaClass"
                    :aria-invalid="errors.details ? 'true' : undefined"
                ></textarea>
                <InputError :message="errors.details" />
            </div>
            <div
                v-if="letter.text !== null"
                class="rounded-[14px] bg-muted/60 px-4 py-3"
                aria-live="polite"
                data-test="case-letter-preview"
            >
                <h3 :class="H3">Preview</h3>
                <p class="mt-1 text-[14px] break-words whitespace-pre-wrap">
                    {{ letter.text }}
                </p>
            </div>
        </form>
        <template #foot>
            <Button variant="outline" @click="letter.open = false"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="case-letter-form"
                :disabled="letter.processing || !letter.template"
                data-test="case-letter-save"
                >{{
                    letter.text === null
                        ? 'Preview'
                        : letter.processing
                          ? 'Issuing…'
                          : 'Issue letter'
                }}</Button
            >
        </template>
    </HrFormDialog>

    <!-- Add a file -->
    <HrFormDialog
        v-model:open="upload.open"
        title="Add a file"
        :hero="formHero"
        width="sm:max-w-[520px]"
        data-test="case-file-dialog"
    >
        <form
            id="case-file-form"
            class="grid gap-1.5"
            @submit.prevent="addFile(added)"
        >
            <ErrorState v-if="failure" :message="failure" />
            <Label for="case-file">File *</Label>
            <p id="case-file-help" class="text-[13px] text-muted-foreground">
                PDF, JPG or PNG, at most 10 MB. It stays with this case only.
            </p>
            <FileChooseButton
                id="case-file"
                ref="chooser"
                accept="application/pdf,image/jpeg,image/png"
                :label="upload.file ? 'Choose another file' : 'Choose file'"
                :status="upload.file ? upload.file.name : 'No file chosen'"
                status-id="case-file-state"
                aria-describedby="case-file-help"
                @change="
                    upload.file =
                        ($event.target as HTMLInputElement).files?.[0] ?? null
                "
            />
            <InputError :message="errors.file" />
            <p v-if="!upload.file" class="text-[13px] text-muted-foreground">
                Choose a file first.
            </p>
        </form>
        <template #foot>
            <Button variant="outline" @click="upload.open = false"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="case-file-form"
                :disabled="upload.processing || !upload.file"
                >{{ upload.processing ? 'Adding…' : 'Add file' }}</Button
            >
        </template>
    </HrFormDialog>

    <OperationalConfirmDialog
        :open="outcome.open"
        title="Record the outcome?"
        description="This closes the case. Nothing more can be added, and the outcome cannot be changed. KPJaya does not end employment or change the account."
        :hero="{
            label: 'Disciplinary case',
            value: props.case.person,
            detail: `Incident on ${props.case.incidentOn}`,
        }"
        destructive
        confirm-label="Record outcome and close"
        cancel-label="Keep open"
        processing-label="Recording…"
        :processing="outcome.processing"
        :error="(blockedShown ? closeBlocked : null) ?? failure"
        @update:open="(v: boolean) => (outcome.open = v)"
        @confirm="close"
    >
        <div class="flex flex-col gap-2">
            <Label id="outcome-label">Decision</Label>
            <OperationalSelect
                :model-value="outcome.code"
                :options="
                    props.case.outcomes.map((o) => ({
                        value: o.code,
                        label: o.label,
                    }))
                "
                label="Decision"
                labelledby="outcome-label"
                placeholder="Select the outcome"
                trigger-class="max-lg:min-h-11"
                @update:model-value="(v) => (outcome.code = String(v))"
            />
            <InputError :message="errors.outcome" />
            <template v-if="chosen?.needsLetter">
                <Label id="outcome-letter-label">Warning letter</Label>
                <OperationalSelect
                    v-if="props.case.warningLetters.length"
                    :model-value="outcome.letter"
                    :options="
                        props.case.warningLetters.map((l) => ({
                            value: l.id,
                            label: `${l.reference}, issued ${l.issuedOn}`,
                        }))
                    "
                    label="Warning letter"
                    labelledby="outcome-letter-label"
                    placeholder="Choose the letter"
                    trigger-class="max-lg:min-h-11"
                    @update:model-value="(v) => (outcome.letter = String(v))"
                />
                <div v-else class="flex flex-wrap items-center gap-x-3">
                    <p class="text-sm">No warning letter issued yet.</p>
                    <button
                        v-if="props.case.letterTemplates.length"
                        type="button"
                        :class="HR_LINK.blue"
                        @click="
                            outcome.open = false;
                            startLetter('warning');
                        "
                    >
                        Issue a warning letter
                    </button>
                    <Link
                        v-else
                        href="/hr/letters?tab=issued"
                        :class="HR_LINK.blue"
                        >HR letters</Link
                    >
                </div>
                <InputError :message="errors.letter_id" />
            </template>
            <Label for="outcome-note">Note (optional)</Label>
            <textarea
                id="outcome-note"
                v-model="outcome.note"
                rows="3"
                :maxlength="props.case.limits.outcomeNote"
                :class="textareaClass"
            ></textarea>
        </div>
    </OperationalConfirmDialog>
</template>
