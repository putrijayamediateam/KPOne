<script setup lang="ts">
// HR-10c /hr/discipline/{id}: one restricted case. Opening this page is recorded before anything is shown. Entries are
// added, never edited; one outcome closes the case. KPJaya never ends employment or changes an account.
import { Head, Link } from '@inertiajs/vue3';
import BackLink from '@/components/BackLink.vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import { ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { useDisciplineCasePage } from '@/composables/hr/useDisciplineCasePage';
import type { DisciplineCasePageProps } from '@/composables/hr/useDisciplineCasePage';

const props = defineProps<DisciplineCasePageProps>();
const {
    errors,
    failure,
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
    chooser,
    upload,
    addFile,
    outcome,
    chosen,
    closeBlocked,
    blockedShown,
    close,
} = useDisciplineCasePage(props);

// Layout B (owner, 9 Dec 2026): the allegation, timeline and entries on the left; the decision on the right.
const CARD =
    'flex flex-col gap-2 rounded-[26px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]';
</script>

<template>
    <Head title="Discipline case" />
    <div class="flex w-full flex-col gap-4 p-4 lg:p-6">
        <PageHeader
            eyebrow="Human Capital · Discipline"
            :title="props.case.person"
        >
            <template #back>
                <BackLink href="/hr/discipline" label="Discipline" />
            </template>
            <template #title-extra>
                <StatusBadge
                    :status="props.case.status"
                    :label="isOpen ? 'Open' : 'Closed'"
                    :tone="isOpen ? 'warning' : 'neutral'"
                />
            </template>
            <template #description>
                Happened {{ props.case.incidentOn }} · opened by
                {{ props.case.openedBy }} on {{ props.case.openedOn }}.
                Restricted: this page and every file opened here are recorded.
            </template>
        </PageHeader>
        <SyntheticNote />
        <ErrorState v-if="failure && !outcome.open" :message="failure" />

        <div
            class="grid grid-cols-[minmax(0,1fr)] items-start gap-4 xl:grid-cols-[minmax(0,1fr)_340px]"
        >
            <div class="flex min-w-0 flex-col gap-4">
                <section
                    aria-labelledby="allegation-title"
                    :class="CARD"
                    data-test="case-allegation"
                >
                    <h2 id="allegation-title" class="text-sm font-semibold">
                        Allegation
                    </h2>
                    <p class="text-sm break-words whitespace-pre-wrap">
                        {{
                            props.case.allegation ?? 'This text cannot be read.'
                        }}
                    </p>
                </section>
                <section
                    aria-labelledby="timeline-title"
                    class="flex flex-col gap-2"
                >
                    <h2 id="timeline-title" class="text-sm font-semibold">
                        Timeline
                    </h2>
                    <ol
                        class="divide-y divide-background rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]"
                        data-test="case-timeline"
                    >
                        <li
                            v-for="(e, i) in props.case.timeline"
                            :key="i"
                            class="flex flex-col gap-1 p-4"
                        >
                            <p class="text-sm font-medium">
                                {{ e.label
                                }}<template v-if="e.occurredOn">
                                    · received {{ e.occurredOn }}</template
                                >
                            </p>
                            <p
                                v-if="e.body"
                                class="text-sm break-words whitespace-pre-wrap"
                            >
                                {{ e.body }}
                            </p>
                            <p
                                v-if="e.letter && e.kind === 'show_cause'"
                                class="text-sm"
                            >
                                <Link
                                    :href="`/hr/letters/${e.letter.id}`"
                                    class="underline underline-offset-4"
                                    >{{ e.letter.reference }}</Link
                                ><template v-if="e.letter.void">
                                    (void)</template
                                >
                            </p>
                            <p v-if="e.file" class="text-sm">
                                <a
                                    :href="`${base}/files/${e.file.id}`"
                                    target="_blank"
                                    rel="noopener"
                                    class="underline underline-offset-4"
                                    >Open
                                    {{
                                        e.file.kind === 'pdf' ? 'PDF' : 'photo'
                                    }}</a
                                >
                                · {{ size(e.file.bytes) }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ e.by }}, {{ e.on }}
                            </p>
                        </li>
                    </ol>
                </section>
                <template v-if="isOpen">
                    <section aria-labelledby="add-note-title" :class="CARD">
                        <h2 id="add-note-title" class="text-sm font-semibold">
                            Add a note
                        </h2>
                        <Label for="case-note" class="sr-only">Note</Label>
                        <textarea
                            id="case-note"
                            v-model="note.text"
                            rows="3"
                            :maxlength="props.case.limits.note"
                            :class="textareaClass"
                            :aria-invalid="errors.note ? 'true' : undefined"
                        ></textarea>
                        <InputError :message="errors.note" />
                        <div>
                            <Button
                                class="max-lg:min-h-11"
                                :disabled="note.processing || !note.text.trim()"
                                data-test="case-add-note"
                                @click="addNote"
                                >Add note</Button
                            >
                            <p
                                v-if="!note.text.trim()"
                                class="mt-1 text-sm text-muted-foreground"
                            >
                                Write the note first.
                            </p>
                        </div>
                    </section>

                    <section aria-labelledby="link-title" :class="CARD">
                        <h2 id="link-title" class="text-sm font-semibold">
                            Link a show-cause letter
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            Issue the letter in HR letters first; it then shows
                            here.
                        </p>
                        <template v-if="props.case.showCauseLetters.length">
                            <Label id="link-letter-label" class="sr-only"
                                >Show-cause letter</Label
                            >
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
                                placeholder="Choose a letter"
                                trigger-class="max-lg:min-h-11"
                                @update:model-value="
                                    (v) => (link.letter = String(v))
                                "
                            />
                            <InputError :message="errors.letter_id" />
                            <div>
                                <Button
                                    variant="outline"
                                    class="max-lg:min-h-11"
                                    :disabled="link.processing || !link.letter"
                                    @click="linkLetter"
                                    >Link letter</Button
                                >
                            </div>
                        </template>
                        <p v-else class="text-sm">
                            No current show-cause letter for
                            {{ props.case.person }}
                            that is not already linked.
                        </p>
                    </section>

                    <section aria-labelledby="reply-title" :class="CARD">
                        <h2 id="reply-title" class="text-sm font-semibold">
                            Record the staff member's reply
                        </h2>
                        <Label for="case-reply">Reply, as received</Label>
                        <textarea
                            id="case-reply"
                            v-model="reply.text"
                            rows="4"
                            :maxlength="props.case.limits.reply"
                            :class="textareaClass"
                            :aria-invalid="errors.reply ? 'true' : undefined"
                        ></textarea>
                        <InputError :message="errors.reply" />
                        <Label for="case-reply-on">Date received</Label>
                        <DateField
                            id="case-reply-on"
                            v-model="reply.receivedOn"
                            :max="props.case.today"
                            :aria-invalid="!!errors.received_on"
                        />
                        <InputError :message="errors.received_on" />
                        <div>
                            <Button
                                variant="outline"
                                class="max-lg:min-h-11"
                                :disabled="
                                    reply.processing || !reply.text.trim()
                                "
                                @click="addReply"
                                >Record reply</Button
                            >
                            <p
                                v-if="!reply.text.trim()"
                                class="mt-1 text-sm text-muted-foreground"
                            >
                                Type the reply first.
                            </p>
                        </div>
                    </section>

                    <section aria-labelledby="file-title" :class="CARD">
                        <h2 id="file-title" class="text-sm font-semibold">
                            Add a file
                        </h2>
                        <p
                            id="case-file-help"
                            class="text-sm text-muted-foreground"
                        >
                            PDF, JPG or PNG, at most 10 MB. Files stay with this
                            case only; they are not in the staff file's
                            documents.
                            {{ props.case.fileCount }} of
                            {{ props.case.limits.files }} used.
                        </p>
                        <FileChooseButton
                            id="case-file"
                            ref="chooser"
                            accept="application/pdf,image/jpeg,image/png"
                            :label="
                                upload.file
                                    ? 'Choose another file'
                                    : 'Choose file'
                            "
                            :status="
                                upload.file
                                    ? upload.file.name
                                    : 'No file chosen'
                            "
                            status-id="case-file-state"
                            aria-describedby="case-file-help"
                            @change="
                                upload.file =
                                    ($event.target as HTMLInputElement)
                                        .files?.[0] ?? null
                            "
                        />
                        <InputError :message="errors.file" />
                        <div>
                            <Button
                                variant="outline"
                                class="max-lg:min-h-11"
                                :disabled="upload.processing || !upload.file"
                                @click="addFile"
                                >Add file</Button
                            >
                            <p
                                v-if="!upload.file"
                                class="mt-1 text-sm text-muted-foreground"
                            >
                                Choose a file first.
                            </p>
                        </div>
                    </section>
                </template>
            </div>
            <aside class="flex min-w-0 flex-col gap-4">
                <section
                    v-if="props.case.outcome"
                    aria-labelledby="outcome-title"
                    :class="CARD"
                    data-test="case-outcome"
                >
                    <!-- prettier-ignore -->
                    <h2 id="outcome-title" class="text-sm font-semibold">Decision</h2>
                    <p class="font-medium">{{ props.case.outcome.label }}</p>
                    <p v-if="props.case.outcome.letter" class="text-sm">
                        Letter
                        <Link
                            :href="`/hr/letters/${props.case.outcome.letter.id}`"
                            class="underline underline-offset-4"
                            >{{ props.case.outcome.letter.reference }}</Link
                        >
                    </p>
                    <p
                        v-if="props.case.outcome.note"
                        class="text-sm break-words whitespace-pre-wrap"
                    >
                        {{ props.case.outcome.note }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        By {{ props.case.outcome.by }} on
                        {{ props.case.outcome.on }}. KPJaya changed no account
                        and ended no employment.
                    </p>
                </section>
                <template v-if="isOpen">
                    <section
                        aria-labelledby="close-title"
                        :class="CARD"
                        data-test="case-close-card"
                    >
                        <h2 id="close-title" class="text-sm font-semibold">
                            Close the case
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            Record the one outcome. The case then closes and
                            nothing more can be added.
                        </p>
                        <div>
                            <Button
                                variant="outline"
                                class="max-lg:min-h-11"
                                data-test="case-close"
                                @click="
                                    outcome.code = '';
                                    outcome.letter = '';
                                    outcome.note = '';
                                    blockedShown = false;
                                    outcome.open = true;
                                "
                                >Record outcome</Button
                            >
                        </div>
                    </section>
                </template>
            </aside>
        </div>

        <OperationalConfirmDialog
            :open="outcome.open"
            title="Record the outcome?"
            description="This closes the case. Nothing more can be added, and the outcome cannot be changed. KPJaya does not end employment or change the account."
            :hero="{
                label: 'Discipline case',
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
                    placeholder="Choose the outcome"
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
                        @update:model-value="
                            (v) => (outcome.letter = String(v))
                        "
                    />
                    <p v-else class="text-sm">
                        Issue the warning letter in
                        <Link
                            href="/hr/letters?tab=issued"
                            class="underline underline-offset-4"
                            >HR letters</Link
                        >
                        first.
                    </p>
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
    </div>
</template>
