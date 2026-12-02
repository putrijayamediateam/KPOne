<script setup lang="ts">
// HR-10a /hr/letters: your own letters (everyone with a staff file) and issued letters and templates (Director, HR
// Manager). Letters are printed and signed by hand; nothing is sent by email or message.
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { EmptyState, ErrorState } from '@/components/ui/state';

import { useLettersPage } from '@/composables/hr/useLettersPage';
import type { LettersPageProps } from '@/composables/hr/useLettersPage';

const props = defineProps<LettersPageProps>();

const {
    errors,
    failure,
    issuedLetter,
    statusLabel,
    tabs,
    selectTab,
    letterUrl,
    option,
    fields,
    activeTemplates,
    workerOptions,
    issue,
    chosenTemplate,
    templateOptions,
    startIssue,
    preview,
    loadPreview,
    confirmIssue,
    workerName,
    sendIssue,
    voiding,
    voidReason,
    voidBusy,
    askVoid,
    sendVoid,
    giving,
    givenOn,
    givenBusy,
    askGiven,
    sendGiven,
    tpl,
    startTemplate,
    detailsAllowed,
    saveTemplate,
    retiring,
    retireBusy,
    askRetire,
    sendRetire,
    textareaClass,
} = useLettersPage(props);

// Clean Look: issued letters are a list with one letter open beside it. Selection is browser-only; Open, Record given,
// Replace and Void use the same routes and dialogs. When the chosen letter is gone, the first one opens.
const selectedIssuedId = ref<string | number | null>(null);
const selectedIssuedList = computed(() => {
    const rows = props.letters.issued;
    const chosen = rows.find((m) => m.id === selectedIssuedId.value) ?? rows[0];

    return chosen ? [chosen] : [];
});

// Demo port: the issue form is the left card of the Issued letters tab, the server preview is the paper in the middle and
// the issued list with its actions is on the right. The form is ready on that tab and resets after an issue.
onMounted(() => {
    if (props.letters.tab === 'issued' && props.letters.canIssue) {
        startIssue();
    }
});
const chip =
    'flex-none whitespace-nowrap rounded-full px-[9px] py-0.5 text-[11.5px] font-semibold';
const TONE = {
    ok: 'bg-success-wash text-success',
    warn: 'bg-warning-wash text-warning',
    info: 'bg-info-wash text-info',
    mute: 'bg-background text-muted-foreground',
} as const;
const issuedChip = (l: { status: string; givenOn: string | null }) =>
    l.status === 'current'
        ? l.givenOn
            ? { text: 'Given', tone: TONE.ok }
            : { text: 'Waiting to be given', tone: TONE.warn }
        : {
              text: statusLabel[l.status as keyof typeof statusLabel],
              tone: l.status === 'replaced' ? TONE.info : TONE.mute,
          };
const rowClass = (on: boolean) =>
    `flex min-h-[52px] w-full items-center gap-2.5 rounded-[14px] px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${on ? 'bg-background shadow-[inset_3px_0_0_#007aff,inset_0_0_0_1px_rgba(0,0,0,0.12)]' : 'hover:bg-accent'}`;
const card = 'rounded-[14px] bg-card shadow-card ring-1 ring-foreground/[0.04]';
const pill =
    'inline-flex min-h-8 items-center gap-1.5 rounded-full px-3 text-[12.5px] max-lg:min-h-11';
const ghost =
    'inline-flex min-h-10 cursor-pointer items-center justify-center rounded-full bg-[#f0f0f3] dark:bg-muted px-3.5 text-[13px] font-semibold text-foreground hover:bg-accent disabled:opacity-50 max-lg:min-h-11';
const templateRow = (t: { id: string }) => issue.template === t.id;
</script>

<template>
    <Head title="Letters" />
    <div
        class="flex min-w-0 flex-1 flex-col text-[14px] leading-[1.45]"
        data-test="hr-letters"
    >
        <header
            class="flex flex-wrap items-center gap-3 border-b border-foreground/5 bg-background/80 px-7 py-3.5 backdrop-blur max-sm:px-4"
        >
            <div class="text-[13px] text-muted-foreground">Human Capital</div>
            <span aria-hidden="true" class="text-[#c7c7cc]">/</span>
            <h1 class="text-[13px] font-semibold">Letters</h1>
            <nav
                v-if="tabs.length > 1"
                aria-label="Letter sections"
                class="ml-3 flex flex-wrap gap-0.5 rounded-full bg-[#e9e9ee] p-[3px] dark:bg-muted"
            >
                <button
                    v-for="t in tabs"
                    :key="t.value"
                    type="button"
                    :aria-pressed="letters.tab === t.value"
                    :class="[
                        pill,
                        letters.tab === t.value
                            ? 'bg-card font-semibold text-foreground shadow-[0_1px_2px_rgba(0,0,0,0.1)]'
                            : 'font-medium text-muted-foreground',
                    ]"
                    @click="selectTab(t.value)"
                >
                    {{ t.label }}
                </button>
            </nav>
            <span class="ml-auto text-[12.5px] text-[#86868b]"
                >Printed, signed by hand and given in person. Nothing is
                sent.</span
            >
        </header>

        <div class="flex flex-col gap-1 px-5 pt-3">
            <SyntheticNote />
        </div>

        <ErrorState
            v-if="failure && !tpl.open && !voiding && !giving"
            class="mx-5 mt-3"
            :message="failure"
        />

        <div
            v-if="issuedLetter"
            :class="[
                card,
                'mx-5 mt-3 flex flex-wrap items-center justify-between gap-3 p-4',
            ]"
            role="status"
            data-test="letter-issued"
        >
            <p class="text-sm">
                The letter is issued. Open it to print, then sign it and give it
                by hand.
            </p>
            <Link :href="letterUrl(issuedLetter)" :class="ghost"
                >Open to print</Link
            >
        </div>

        <!-- My letters -->
        <section
            v-if="letters.tab === 'mine'"
            aria-labelledby="my-letters-title"
            class="flex flex-col gap-3 px-5 pt-4 pb-5"
            data-test="my-letters"
        >
            <div :class="[card, 'flex max-w-3xl flex-col gap-0.5 p-4']">
                <h2
                    id="my-letters-title"
                    class="px-1.5 pb-2 text-[17px] font-semibold tracking-[-0.01em]"
                >
                    My letters
                </h2>
                <EmptyState
                    v-if="!letters.mine.length"
                    title="No letters for you."
                    description="When HR issues a letter to you, it appears here."
                />
                <ul v-else class="flex flex-col">
                    <li
                        v-for="letter in letters.mine"
                        :key="letter.id"
                        class="flex min-h-11 flex-wrap items-center justify-between gap-3 border-b border-background px-1.5 py-2"
                        data-test="my-letter"
                    >
                        <div class="min-w-0">
                            <p class="font-medium break-words">
                                {{ letter.title }}
                            </p>
                            <p class="text-xs text-[#86868b]">
                                {{ letter.reference }} · issued
                                {{ letter.issuedOn }}
                                <template v-if="letter.givenOn">
                                    · given {{ letter.givenOn }}</template
                                ><template v-if="letter.replacedBy">
                                    · replaced by
                                    {{ letter.replacedBy }}</template
                                >
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span
                                v-if="letter.status !== 'current'"
                                :class="[chip, issuedChip(letter).tone]"
                                >{{ statusLabel[letter.status] }}</span
                            >
                            <Link
                                :href="letterUrl(letter.id)"
                                :class="ghost"
                                :aria-label="`Open ${letter.title}, ${letter.reference}`"
                                >Open</Link
                            >
                        </div>
                    </li>
                </ul>
            </div>
        </section>

        <!-- Issued letters (Director, HR Manager) -->
        <div
            v-if="letters.tab === 'issued'"
            class="grid items-start gap-4 px-5 pt-4 pb-5 xl:grid-cols-[300px_minmax(0,1fr)_330px]"
            data-test="issued-letters"
        >
            <aside class="flex min-w-0 flex-col gap-3.5">
                <form
                    id="letter-form"
                    :class="[card, 'flex flex-col gap-3 p-[18px]']"
                    data-test="issue-sheet"
                    @submit.prevent="confirmIssue = true"
                >
                    <h2
                        id="issued-title"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        {{
                            issue.replaces
                                ? `Replace ${issue.replacesReference}`
                                : 'Issue a letter'
                        }}
                    </h2>
                    <p v-if="issue.replaces" class="text-xs text-[#86868b]">
                        The new letter gets the next number, and the old one
                        becomes void as replaced. Both are kept.
                        <button
                            type="button"
                            class="min-h-11 cursor-pointer font-semibold underline underline-offset-4 lg:min-h-0"
                            @click="startIssue()"
                        >
                            Cancel
                        </button>
                    </p>
                    <ErrorState v-if="failure" :message="failure" />
                    <div class="grid gap-1.5">
                        <Label id="issue-worker-label">Staff file *</Label>
                        <OperationalSelect
                            :model-value="issue.worker"
                            :options="workerOptions"
                            label="Staff file"
                            labelledby="issue-worker-label"
                            placeholder="Choose a staff file"
                            :disabled="!!issue.replaces"
                            trigger-class="max-lg:min-h-11"
                            @update:model-value="
                                (v) => (issue.worker = String(v))
                            "
                        />
                        <InputError :message="errors.worker_id" />
                    </div>
                    <div class="grid gap-1.5">
                        <span
                            id="issue-template-label"
                            class="text-[13px] font-medium"
                            >Template *</span
                        >
                        <p
                            v-if="!activeTemplates.length"
                            id="issue-hint"
                            class="text-sm text-muted-foreground"
                        >
                            Add a template first.
                        </p>
                        <button
                            v-for="t in activeTemplates.filter((x) =>
                                templateOptions.some((o) => o.value === x.id),
                            )"
                            :key="t.id"
                            type="button"
                            :class="rowClass(templateRow(t))"
                            :aria-pressed="templateRow(t)"
                            @click="issue.template = t.id"
                        >
                            <span class="min-w-0 flex-1 text-left"
                                ><span class="block font-medium">{{
                                    t.title
                                }}</span
                                ><span class="text-xs text-[#86868b]"
                                    >Version {{ t.version
                                    }}<template v-if="t.hasDetails">
                                        · takes a paragraph</template
                                    ></span
                                ></span
                            >
                            <span :class="[chip, TONE.mute]">{{
                                t.typeLabel
                            }}</span>
                        </button>
                        <InputError :message="errors.template_id" />
                    </div>
                    <InputError :message="errors.language" />
                    <div v-if="chosenTemplate?.hasDetails" class="grid gap-1.5">
                        <Label for="issue-details"
                            >Paragraph for this letter *</Label
                        >
                        <textarea
                            id="issue-details"
                            v-model="issue.details"
                            rows="4"
                            maxlength="2000"
                            class="min-h-[72px] w-full rounded-[14px] border-0 bg-background px-3.5 py-3 text-[13px] text-[#3a3a3c] focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                            aria-describedby="issue-details-help"
                            :aria-invalid="errors.details ? 'true' : undefined"
                        ></textarea>
                        <p
                            id="issue-details-help"
                            class="text-xs text-[#86868b]"
                        >
                            It fills {details} in the template. Plain text,
                            {{ issue.details.length }} of 2,000 characters.
                        </p>
                        <InputError :message="errors.details" />
                    </div>
                    <button
                        type="button"
                        :class="ghost"
                        :disabled="
                            !issue.worker || !issue.template || preview.busy
                        "
                        data-test="letter-preview"
                        @click="loadPreview"
                    >
                        {{ preview.busy ? 'Checking…' : 'Preview' }}
                    </button>
                    <p
                        v-if="preview.error"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ preview.error }}
                    </p>
                    <span class="text-xs text-[#86868b]"
                        >Nobody issues a letter to themselves. A letter to the
                        Director or the HR Manager is issued only by a
                        Director.</span
                    >
                </form>
                <section
                    :class="[
                        card,
                        'hidden flex-col gap-1.5 px-[18px] py-4 xl:flex',
                    ]"
                >
                    <h2 class="text-[15px] font-semibold">Templates</h2>
                    <span class="text-[12.5px] text-muted-foreground"
                        >KPOne ships no letter wording. Have the clinic's
                        adviser approve each template before real use. A change
                        is a new template version.</span
                    >
                </section>
            </aside>

            <main
                class="flex min-w-0 flex-col items-center gap-3 rounded-[14px] bg-[#ebebef] p-[18px] dark:bg-muted"
            >
                <div class="flex flex-wrap items-center gap-2.5 self-stretch">
                    <h2 class="text-[17px] font-semibold tracking-[-0.01em]">
                        Server preview
                    </h2>
                    <span class="text-[12.5px] text-muted-foreground"
                        >Check it, then issue. The letter gets the next number
                        and cannot be edited.</span
                    >
                    <div
                        role="group"
                        aria-label="Language"
                        class="ml-auto flex gap-0.5 rounded-full bg-[#dcdce2] p-[3px]"
                    >
                        <button
                            v-for="l in [
                                { value: 'en', label: 'English' },
                                { value: 'bm', label: 'Bahasa Melayu' },
                            ]"
                            :key="l.value"
                            type="button"
                            :aria-pressed="issue.language === l.value"
                            :class="[
                                pill,
                                issue.language === l.value
                                    ? 'bg-card font-semibold text-foreground shadow-[0_1px_2px_rgba(0,0,0,0.1)]'
                                    : 'font-medium text-muted-foreground',
                            ]"
                            @click="issue.language = l.value"
                        >
                            {{ l.label }}
                        </button>
                    </div>
                </div>
                <article
                    v-if="preview.text !== null"
                    aria-label="Letter preview"
                    class="relative flex w-full max-w-[560px] flex-col gap-3 rounded-md bg-card p-[40px_44px] text-[12.5px] text-[#1b1b1f] shadow-[0_12px_32px_rgba(0,0,0,0.12)] max-sm:p-6"
                    data-test="letter-preview-text"
                >
                    <span
                        aria-hidden="true"
                        class="pointer-events-none absolute inset-x-0 top-[44%] -rotate-[24deg] text-center text-5xl font-bold tracking-[0.08em] text-brand/10"
                        >PREVIEW</span
                    >
                    <div class="font-bold underline">{{ preview.title }}</div>
                    <p class="leading-[1.55] break-words whitespace-pre-wrap">
                        {{ preview.text }}
                    </p>
                    <span class="text-xs text-muted-foreground"
                        >The number replaces "……" when you issue.</span
                    >
                </article>
                <p
                    v-else
                    id="issue-needs-preview"
                    class="w-full max-w-[560px] rounded-md bg-card px-6 py-10 text-center text-[13px] text-muted-foreground"
                >
                    Preview the letter first.
                </p>
                <span class="text-xs text-muted-foreground"
                    >The issued copy keeps the letterhead and template version
                    as they were.</span
                >
                <button
                    type="submit"
                    form="letter-form"
                    class="min-h-12 w-full max-w-[560px] cursor-pointer rounded-full bg-primary text-[15px] font-semibold text-primary-foreground disabled:opacity-50 xl:hidden"
                    :disabled="preview.text === null || issue.processing"
                    :aria-describedby="
                        preview.text === null
                            ? 'issue-needs-preview'
                            : undefined
                    "
                    data-test="letter-issue-save-phone"
                >
                    {{ issue.processing ? 'Issuing…' : 'Issue letter' }}
                </button>
            </main>

            <aside class="flex min-w-0 flex-col gap-3.5">
                <section
                    aria-labelledby="h-issued"
                    :class="[card, 'flex flex-col gap-0.5 px-3 pt-4 pb-2.5']"
                >
                    <div class="flex items-center justify-between px-2 pb-2">
                        <h2
                            id="h-issued"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Issued
                        </h2>
                        <span class="text-[12.5px] text-[#86868b]"
                            >newest first</span
                        >
                    </div>
                    <EmptyState
                        v-if="!letters.issued.length"
                        title="No letters issued yet."
                        description="Add a template, then issue a letter to a staff file."
                    />
                    <ul
                        v-else
                        class="flex flex-col gap-0.5"
                        data-test="issued-list"
                        aria-label="Issued letters"
                    >
                        <li v-for="m in letters.issued" :key="m.id">
                            <button
                                type="button"
                                :class="
                                    rowClass(selectedIssuedList[0]?.id === m.id)
                                "
                                :aria-pressed="
                                    selectedIssuedList[0]?.id === m.id
                                "
                                @click="selectedIssuedId = m.id"
                            >
                                <span class="min-w-0 flex-1 text-left"
                                    ><span
                                        class="block font-medium tabular-nums"
                                        >{{ m.reference }}</span
                                    ><span class="text-xs text-[#86868b]"
                                        >{{ m.recipient }} · {{ m.title }}</span
                                    ></span
                                >
                                <span :class="[chip, issuedChip(m).tone]">{{
                                    issuedChip(m).text
                                }}</span>
                            </button>
                        </li>
                    </ul>
                    <div
                        v-for="letter in selectedIssuedList"
                        :key="letter.id"
                        class="flex flex-col gap-2 px-2 pt-2"
                        data-test="issued-letter"
                    >
                        <span class="flex flex-wrap items-center gap-2"
                            ><span class="text-[12.5px] font-semibold"
                                >Selected: {{ letter.reference }}</span
                            ><span
                                :class="[chip, issuedChip(letter).tone]"
                                data-test="letter-given-state"
                                >{{ issuedChip(letter).text }}</span
                            ></span
                        >
                        <p class="text-xs text-[#86868b]">
                            {{ letter.typeLabel }} · {{ letter.language }} ·
                            issued {{ letter.issuedOn }} by {{ letter.issuedBy
                            }}<template v-if="letter.givenOn">
                                · given {{ letter.givenOn }}</template
                            ><template v-if="letter.voidReason">
                                · void ({{ letter.voidReason }})</template
                            ><template v-if="letter.replacedBy">
                                · replaced by {{ letter.replacedBy }}</template
                            >
                        </p>
                        <p
                            v-if="letter.refusal"
                            class="text-sm text-muted-foreground"
                        >
                            {{ letter.refusal }}
                        </p>
                        <div
                            v-if="!letter.refusal"
                            class="flex flex-wrap items-center gap-1.5"
                        >
                            <Link
                                :href="letterUrl(letter.id)"
                                :class="ghost"
                                :aria-label="`Open ${letter.reference}`"
                                >Open</Link
                            >
                            <template v-if="letter.status === 'current'">
                                <button
                                    v-if="!letter.givenOn"
                                    type="button"
                                    :class="ghost"
                                    :aria-label="`Record when ${letter.reference} was given`"
                                    data-test="letter-given"
                                    @click="askGiven(letter)"
                                >
                                    Record given
                                </button>
                                <button
                                    type="button"
                                    :class="ghost"
                                    :disabled="!activeTemplates.length"
                                    :aria-label="`Replace ${letter.reference}`"
                                    data-test="letter-replace"
                                    @click="startIssue(letter)"
                                >
                                    Replace
                                </button>
                                <button
                                    type="button"
                                    class="min-h-10 cursor-pointer rounded-full px-3 text-[13px] font-semibold text-[#a3134b] max-lg:min-h-11"
                                    :aria-label="`Void ${letter.reference}`"
                                    data-test="letter-void"
                                    @click="askVoid(letter)"
                                >
                                    Void…
                                </button>
                            </template>
                        </div>
                    </div>
                    <span class="px-2 pt-2 text-xs text-[#86868b]"
                        >Replace gives a new number and voids the old one as
                        replaced. Void needs a reason. Both are kept.</span
                    >
                </section>
                <button
                    type="submit"
                    form="letter-form"
                    class="hidden min-h-12 cursor-pointer rounded-full bg-primary text-[15px] font-semibold text-primary-foreground disabled:opacity-50 xl:block"
                    :disabled="preview.text === null || issue.processing"
                    :aria-describedby="
                        preview.text === null
                            ? 'issue-needs-preview'
                            : undefined
                    "
                    data-test="letter-issue-save"
                >
                    {{ issue.processing ? 'Issuing…' : 'Issue letter' }}
                </button>
            </aside>
            <section
                :class="[
                    card,
                    'flex flex-col gap-1.5 px-[18px] py-4 xl:hidden',
                ]"
            >
                <h2 class="text-[15px] font-semibold">Templates</h2>
                <span class="text-[12.5px] text-muted-foreground"
                    >KPOne ships no letter wording. Have the clinic's adviser
                    approve each template before real use. A change is a new
                    template version.</span
                >
            </section>
        </div>

        <!-- Templates (Director, HR Manager) -->
        <section
            v-if="letters.tab === 'templates'"
            aria-labelledby="templates-title"
            class="flex flex-col gap-3 px-5 pt-4 pb-5"
            data-test="letter-templates"
        >
            <div :class="[card, 'flex max-w-3xl flex-col gap-2 p-4']">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2
                        id="templates-title"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Templates
                    </h2>
                    <button
                        type="button"
                        :class="ghost"
                        data-test="template-new"
                        @click="startTemplate()"
                    >
                        New template
                    </button>
                </div>
                <p class="text-sm text-muted-foreground">
                    KPOne ships no letter wording. Have the clinic's adviser
                    approve each template before real use.
                </p>
                <EmptyState
                    v-if="!letters.templates.length"
                    title="No templates yet."
                    description="Write the clinic's own wording in English and Malay."
                />
                <ul v-else class="flex flex-col">
                    <li
                        v-for="template in letters.templates"
                        :key="template.id"
                        class="flex min-h-11 flex-wrap items-center justify-between gap-3 border-b border-background py-2"
                        data-test="letter-template"
                    >
                        <div class="min-w-0">
                            <p class="font-medium break-words">
                                {{ template.title }}
                            </p>
                            <p class="text-xs text-[#86868b]">
                                {{ template.typeLabel }} · version
                                {{ template.version }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                v-if="template.retired"
                                :class="[chip, TONE.mute]"
                                >Retired</span
                            >
                            <template v-else>
                                <button
                                    type="button"
                                    :class="ghost"
                                    :aria-label="`Edit ${template.title}`"
                                    @click="startTemplate(template)"
                                >
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    :class="ghost"
                                    :aria-label="`Retire ${template.title}`"
                                    @click="askRetire(template)"
                                >
                                    Retire
                                </button>
                            </template>
                        </div>
                    </li>
                </ul>
            </div>
        </section>

        <OperationalConfirmDialog
            :open="confirmIssue"
            :title="
                issue.replaces ? 'Issue the replacement?' : 'Issue this letter?'
            "
            :description="`${preview.title} for ${workerName}. It gets the next number and cannot be edited.${issue.replaces ? ` ${issue.replacesReference} becomes void as replaced.` : ''}`"
            :confirm-label="
                issue.replaces ? 'Issue replacement' : 'Issue letter'
            "
            processing-label="Issuing…"
            :processing="issue.processing"
            @update:open="(v: boolean) => (confirmIssue = v)"
            @confirm="sendIssue"
        />

        <OperationalConfirmDialog
            :open="voiding !== null"
            title="Void this letter?"
            :description="
                voiding
                    ? `${voiding.reference} for ${voiding.recipient}. It stays on record as void with its reason, and the number is never used again.`
                    : ''
            "
            destructive
            confirm-label="Void"
            processing-label="Voiding…"
            :processing="voidBusy"
            :error="failure"
            @update:open="(v: boolean) => !v && (voiding = null)"
            @confirm="sendVoid"
        >
            <div v-if="voiding" class="grid gap-1.5 px-1 pt-2">
                <Label id="void-reason-label">Why *</Label>
                <OperationalSelect
                    :model-value="voidReason"
                    :options="option(letters.voidReasons)"
                    label="Why"
                    labelledby="void-reason-label"
                    placeholder="Choose a reason"
                    trigger-class="max-lg:min-h-11"
                    @update:model-value="(v) => (voidReason = String(v))"
                />
                <InputError :message="errors.reason" />
            </div>
        </OperationalConfirmDialog>

        <OperationalConfirmDialog
            :open="giving !== null"
            title="Record when it was given"
            :description="
                giving
                    ? `${giving.reference} for ${giving.recipient}. Recorded once.`
                    : ''
            "
            confirm-label="Record"
            processing-label="Saving…"
            :processing="givenBusy"
            :error="failure"
            @update:open="(v: boolean) => !v && (giving = null)"
            @confirm="sendGiven"
        >
            <div v-if="giving" class="grid gap-1.5 px-1 pt-2">
                <Label for="given-on">Given on *</Label>
                <DateField
                    id="given-on"
                    v-model="givenOn"
                    :max="letters.today"
                    :aria-invalid="!!errors.given_on"
                />
                <InputError :message="errors.given_on" />
            </div>
        </OperationalConfirmDialog>

        <!-- Template sheet -->
        <Sheet v-model:open="tpl.open">
            <SheetContent
                class="w-full overflow-y-auto sm:max-w-lg"
                data-test="template-sheet"
            >
                <SheetHeader>
                    <SheetTitle>{{
                        tpl.id ? 'Edit template' : 'New template'
                    }}</SheetTitle>
                    <SheetDescription
                        >Each save is a new version. Letters already issued keep
                        their own text.</SheetDescription
                    >
                </SheetHeader>
                <form
                    class="flex flex-col gap-4 px-4 pb-6"
                    @submit.prevent="saveTemplate"
                >
                    <ErrorState v-if="failure" :message="failure" />
                    <div v-if="!tpl.id" class="grid gap-1.5">
                        <Label id="tpl-type-label">Kind of letter *</Label>
                        <OperationalSelect
                            :model-value="tpl.type"
                            :options="option(letters.types)"
                            label="Kind of letter"
                            labelledby="tpl-type-label"
                            placeholder="Choose a kind"
                            trigger-class="max-lg:min-h-11"
                            @update:model-value="(v) => (tpl.type = String(v))"
                        />
                        <InputError :message="errors.type" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="tpl-title">English title *</Label>
                        <Input
                            id="tpl-title"
                            v-model="tpl.title"
                            maxlength="80"
                            class="max-lg:h-11"
                            :aria-invalid="!!errors.title"
                        />
                        <InputError :message="errors.title" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="tpl-title-bm">Malay title *</Label>
                        <Input
                            id="tpl-title-bm"
                            v-model="tpl.titleBm"
                            maxlength="80"
                            class="max-lg:h-11"
                            aria-describedby="tpl-title-bm-help"
                            :aria-invalid="!!errors.title_bm"
                        />
                        <p
                            id="tpl-title-bm-help"
                            class="text-xs text-muted-foreground"
                        >
                            A Malay letter prints the Malay title.
                        </p>
                        <InputError :message="errors.title_bm" />
                    </div>
                    <p
                        id="tpl-fields-help"
                        class="text-xs text-muted-foreground"
                    >
                        Fields KPOne fills: {{ fields }}.
                        <template v-if="detailsAllowed"
                            >{details} is the paragraph you write for each
                            letter.</template
                        ><template v-else
                            >{details} is only for warning and show-cause
                            letters.</template
                        >
                    </p>
                    <div class="grid gap-1.5">
                        <Label for="tpl-en">English text *</Label>
                        <textarea
                            id="tpl-en"
                            v-model="tpl.bodyEn"
                            rows="10"
                            maxlength="5000"
                            :class="textareaClass"
                            aria-describedby="tpl-fields-help"
                            :aria-invalid="errors.body_en ? 'true' : undefined"
                        ></textarea>
                        <InputError :message="errors.body_en" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="tpl-bm">Malay text *</Label>
                        <textarea
                            id="tpl-bm"
                            v-model="tpl.bodyBm"
                            rows="10"
                            maxlength="5000"
                            :class="textareaClass"
                            aria-describedby="tpl-fields-help"
                            :aria-invalid="errors.body_bm ? 'true' : undefined"
                        ></textarea>
                        <InputError :message="errors.body_bm" />
                    </div>
                    <Button
                        type="submit"
                        class="max-lg:min-h-11"
                        :disabled="tpl.processing"
                        data-test="template-save"
                    >
                        {{ tpl.processing ? 'Saving…' : 'Save template' }}
                    </Button>
                </form>
            </SheetContent>
        </Sheet>

        <OperationalConfirmDialog
            :open="retiring !== null"
            title="Retire this template?"
            :description="
                retiring
                    ? `${retiring.title}. It can no longer be used to issue letters. Letters already issued are kept.`
                    : ''
            "
            confirm-label="Retire"
            cancel-label="Keep template"
            processing-label="Retiring…"
            :processing="retireBusy"
            :error="failure"
            @update:open="(v: boolean) => !v && (retiring = null)"
            @confirm="sendRetire"
        />
    </div>
</template>
