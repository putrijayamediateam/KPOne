<script setup lang="ts">
// HR-10a /hr/letters: your own letters (everyone with a staff file) and issued letters and templates (Director, HR
// Manager). Letters are printed and signed by hand; nothing is sent by email or message.
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import HelpfulInfo from '@/components/billing/HelpfulInfo.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';

import { useLettersPage } from '@/composables/hr/useLettersPage';
import type { LettersPageProps } from '@/composables/hr/useLettersPage';
import { openRow } from '@/composables/useRowLink';

const props = defineProps<LettersPageProps>();

const {
    errors,
    failure,
    issuedLetter,
    statusLabel,
    tabs,
    selectTab,
    shownTab,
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

// Layout B (owner, 9 Dec 2026): the issued list with status pills on the left, the chosen letter in a blue card on the
// right, and issuing (form, server preview, Issue letter) in a sheet. Selection is browser-only; Open, Record given,
// Replace and Void use the same routes and dialogs. When the chosen letter is not in the list, the first one shows.
type IssuedFilter = '' | 'waiting' | 'given' | 'closed';
const issuedFilter = ref<IssuedFilter>('');
const inFilter = (
    l: { status: string; givenOn: string | null },
    f: IssuedFilter,
) =>
    f === 'waiting'
        ? l.status === 'current' && !l.givenOn
        : f === 'given'
          ? l.status === 'current' && !!l.givenOn
          : f === 'closed'
            ? l.status !== 'current'
            : true;
const issuedPills = computed(() =>
    (
        [
            ['', 'All'],
            ['waiting', 'Waiting'],
            ['given', 'Given'],
            ['closed', 'Void'],
        ] as [IssuedFilter, string][]
    ).map(([value, label]) => ({
        value,
        label,
        count: props.letters.issued.filter((l) => inFilter(l, value)).length,
    })),
);
const shownIssued = computed(() =>
    props.letters.issued.filter((l) => inFilter(l, issuedFilter.value)),
);
const selectedIssuedId = ref<string | number | null>(null);
const selectedIssuedList = computed(() => {
    const rows = shownIssued.value;
    const chosen = rows.find((m) => m.id === selectedIssuedId.value) ?? rows[0];

    return chosen ? [chosen] : [];
});
const pillBadge =
    'rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold tabular-nums text-primary-foreground';
const blueCard =
    'rounded-[26px] bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]';
const chip =
    'flex-none whitespace-nowrap rounded-full px-[9px] py-0.5 text-xs font-semibold';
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
// Owner, 9 Dec 2026 (option 2): the chosen row uses row-chosen and a semibold name.
const rowClass = (on: boolean) =>
    `flex min-h-[52px] w-full cursor-pointer items-center gap-2.5 rounded-[14px] px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${on ? 'row-chosen' : 'hover:bg-muted/60'}`;
const card = 'rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]';
const pill =
    'inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8';
const ghost =
    'inline-flex min-h-10 cursor-pointer items-center justify-center rounded-full bg-[#f0f0f3] dark:bg-muted px-3.5 text-[13px] font-semibold text-foreground hover:bg-accent disabled:opacity-50 max-lg:min-h-11';
const templateRow = (t: { id: string }) => issue.template === t.id;
// Owner, 10 Dec 2026 (template panel, B): English and Malay are tabs over one group; both stay mounted.
const tplLang = ref<'en' | 'bm'>('en');
watch(
    () => tpl.open,
    (open) => {
        if (open) {
            tplLang.value = 'en';
        }
    },
);
const tplLangHasError = (l: 'en' | 'bm') =>
    l === 'en'
        ? !!(errors.value.title || errors.value.body_en)
        : !!(errors.value.title_bm || errors.value.body_bm);
</script>

<template>
    <Head title="Letters" />
    <div
        class="flex min-w-0 flex-1 flex-col gap-4 pt-4 pb-5 text-[14px] leading-[1.45]"
        data-test="hr-letters"
    >
        <!-- Notices hub (owner, 9 Dec 2026): the same page header as Memos, SOPs and Messages. -->
        <!-- Owner, 9 Dec 2026: on every width the order is title, branch line, hub tabs, then this page's section pills.
             Below 1024 px the header lets its parts join this column so the hub tabs can sit before the section pills. -->
        <div
            class="mx-5 flex flex-col gap-4 max-lg:gap-3 max-lg:[&>header>.kp-control-group]:order-2"
        >
            <PageHeader
                eyebrow="Human Capital"
                title="Letters"
                class="max-lg:contents"
            >
                <template v-if="tabs.length > 1" #actions>
                    <nav
                        aria-label="Letter sections"
                        class="relative inline-flex max-w-full items-center gap-0.5 overflow-x-auto rounded-full bg-muted p-1 lg:flex-wrap"
                    >
                        <SlidingPill remember="hr-letters-tabs" />
                        <button
                            v-for="t in tabs"
                            :key="t.value"
                            type="button"
                            :aria-pressed="shownTab === t.value"
                            :class="[
                                pill,
                                'shrink-0',
                                shownTab === t.value
                                    ? 'font-semibold text-foreground'
                                    : '',
                            ]"
                            @click="selectTab(t.value)"
                        >
                            {{ t.label }}
                        </button>
                    </nav>
                </template>
            </PageHeader>
            <div class="max-lg:order-1">
                <HrHubTabs hub="notices" current="letters" />
            </div>
        </div>
        <div class="mx-5 -mt-2 flex flex-wrap items-center gap-x-3 gap-y-1">
            <p class="text-[13px] text-muted-foreground">
                Printed, signed by hand and given in person. Nothing is sent.
            </p>
            <SyntheticNote />
        </div>

        <ErrorState
            v-if="failure && !tpl.open && !voiding && !giving && !issue.open"
            class="mx-5"
            :message="failure"
        />

        <div
            v-if="issuedLetter"
            :class="[
                card,
                'mx-5 flex flex-wrap items-center justify-between gap-3 p-4',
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
            v-if="shownTab === 'mine'"
            aria-labelledby="my-letters-title"
            class="mx-5 grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]"
            data-test="my-letters"
        >
            <div :class="[card, 'flex min-w-0 flex-col gap-0.5 p-4']">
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
                <ul v-else class="flex flex-col gap-0.5">
                    <li
                        v-for="letter in letters.mine"
                        :key="letter.id"
                        class="flex min-h-11 cursor-pointer flex-wrap items-center justify-between gap-3 rounded-xl px-2.5 py-2 transition-colors hover:bg-muted/60"
                        data-test="my-letter"
                        @click="openRow($event, letterUrl(letter.id))"
                    >
                        <div class="min-w-0">
                            <p class="font-medium break-words">
                                {{ letter.title }}
                            </p>
                            <p class="text-xs text-muted-foreground">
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
            <HelpfulInfo
                about="Letters HR gives you, printed, signed by hand and given in person."
                :tips="[
                    'A replaced letter shows the number of the one that took its place.',
                ]"
            />
        </section>

        <!-- Issued letters (Director, HR Manager) -->
        <div
            v-if="shownTab === 'issued'"
            class="mx-5 flex min-w-0 flex-col gap-4"
            data-test="issued-letters"
        >
            <div class="flex flex-wrap items-center gap-3">
                <div
                    v-if="letters.issued.length"
                    class="relative inline-flex max-w-full items-center gap-0.5 overflow-x-auto rounded-full bg-muted p-1"
                    role="group"
                    aria-label="Show letters"
                    data-test="issued-filter"
                >
                    <SlidingPill />
                    <button
                        v-for="f in issuedPills"
                        :key="f.value"
                        type="button"
                        :class="[
                            pill,
                            'shrink-0 max-sm:px-2.5',
                            issuedFilter === f.value
                                ? 'font-semibold text-foreground'
                                : '',
                        ]"
                        :aria-pressed="issuedFilter === f.value"
                        @click="issuedFilter = f.value"
                    >
                        {{ f.label }}
                        <span :class="pillBadge">{{ f.count }}</span>
                    </button>
                </div>
                <Button
                    v-if="letters.canIssue"
                    class="ml-auto max-lg:min-h-11"
                    :disabled="!activeTemplates.length"
                    data-test="letter-issue-open"
                    @click="startIssue()"
                >
                    Issue a letter
                </Button>
            </div>

            <div
                class="grid min-w-0 items-start gap-4 lg:grid-cols-[20rem_minmax(0,1fr)]"
            >
                <div class="flex min-w-0 flex-col gap-4">
                    <section
                        aria-labelledby="h-issued"
                        :class="[card, 'flex flex-col gap-1 p-3']"
                    >
                        <div
                            class="flex items-center justify-between px-2 pb-1"
                        >
                            <h2
                                id="h-issued"
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                Issued
                            </h2>
                            <span class="text-[12.5px] text-muted-foreground"
                                >newest first</span
                            >
                        </div>
                        <EmptyState
                            v-if="!letters.issued.length"
                            title="No letters issued yet."
                            description="Add a template, then issue a letter to a staff file."
                        />
                        <p
                            v-else-if="!shownIssued.length"
                            class="px-2 pb-2 text-sm text-muted-foreground"
                        >
                            No letters here.
                        </p>
                        <ul
                            v-else
                            class="flex flex-col gap-0.5"
                            data-test="issued-list"
                            aria-label="Issued letters"
                        >
                            <li v-for="m in shownIssued" :key="m.id">
                                <button
                                    type="button"
                                    :class="[
                                        'flex min-h-[52px] w-full cursor-pointer items-center gap-2.5 rounded-xl px-2.5 py-1.5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                        selectedIssuedList[0]?.id === m.id
                                            ? 'row-chosen'
                                            : 'hover:bg-muted/60',
                                    ]"
                                    :aria-pressed="
                                        selectedIssuedList[0]?.id === m.id
                                    "
                                    @click="selectedIssuedId = m.id"
                                >
                                    <span class="min-w-0 flex-1 text-left"
                                        ><span
                                            class="block tabular-nums"
                                            :class="
                                                selectedIssuedList[0]?.id ===
                                                m.id
                                                    ? 'font-semibold'
                                                    : 'font-medium'
                                            "
                                            >{{ m.reference }}</span
                                        ><span
                                            class="text-xs text-muted-foreground"
                                            >{{ m.recipient }} ·
                                            {{ m.title }}</span
                                        ></span
                                    >
                                    <span :class="[chip, issuedChip(m).tone]">{{
                                        issuedChip(m).text
                                    }}</span>
                                </button>
                            </li>
                        </ul>
                    </section>
                    <HelpfulInfo
                        class="max-lg:hidden"
                        about="Letters are printed, signed by hand and given in person. KPJaya sends nothing."
                        :tips="[
                            'Replace gives a new number and voids the old one as replaced. Void needs a reason. Both are kept.',
                            'The issued copy keeps the letterhead and template version as they were.',
                            'Have the clinic\'s adviser approve each template before real use.',
                        ]"
                    />
                </div>

                <section
                    v-for="letter in selectedIssuedList"
                    :key="letter.id"
                    :class="[blueCard, 'flex min-w-0 flex-col gap-4 p-5']"
                    aria-label="Chosen letter"
                    data-test="issued-letter"
                >
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-muted-foreground">
                                {{ letter.typeLabel }}
                            </p>
                            <h2
                                class="text-lg font-semibold break-words tabular-nums"
                            >
                                {{ letter.reference }}
                            </h2>
                        </div>
                        <span
                            :class="[chip, issuedChip(letter).tone]"
                            data-test="letter-given-state"
                            >{{ issuedChip(letter).text }}</span
                        >
                    </div>
                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-muted-foreground">Staff</dt>
                            <dd class="font-medium break-words">
                                {{ letter.recipient }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Letter</dt>
                            <dd class="break-words">
                                {{ letter.title }} · {{ letter.language }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Issued</dt>
                            <dd>
                                {{ letter.issuedOn }} by {{ letter.issuedBy }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Given</dt>
                            <dd>{{ letter.givenOn ?? 'Not yet' }}</dd>
                        </div>
                        <div v-if="letter.voidReason" class="sm:col-span-2">
                            <dt class="text-muted-foreground">Void</dt>
                            <dd>{{ letter.voidReason }}</dd>
                        </div>
                        <div v-if="letter.replacedBy" class="sm:col-span-2">
                            <dt class="text-muted-foreground">Replaced by</dt>
                            <dd class="tabular-nums">
                                {{ letter.replacedBy }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="letter.refusal"
                        class="rounded-xl bg-background/60 p-3 text-sm text-muted-foreground"
                    >
                        {{ letter.refusal }}
                    </p>
                    <div v-else class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="letterUrl(letter.id)"
                            class="inline-flex min-h-10 cursor-pointer items-center justify-center rounded-full bg-primary px-4 text-[13px] font-semibold text-primary-foreground hover:bg-primary/90 max-lg:min-h-11"
                            :aria-label="`Open ${letter.reference}`"
                            >Open to print</Link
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
                                :class="[ghost, 'text-destructive']"
                                :aria-label="`Void ${letter.reference}`"
                                data-test="letter-void"
                                @click="askVoid(letter)"
                            >
                                Void…
                            </button>
                        </template>
                    </div>
                </section>
                <HelpfulInfo
                    class="lg:hidden"
                    about="Letters are printed, signed by hand and given in person. KPJaya sends nothing."
                    :tips="[
                        'Replace gives a new number and voids the old one as replaced. Void needs a reason. Both are kept.',
                        'The issued copy keeps the letterhead and template version as they were.',
                        'Have the clinic\'s adviser approve each template before real use.',
                    ]"
                />
            </div>
        </div>

        <!-- Issue a letter: form, server preview and Issue letter in one sheet. -->
        <Sheet v-model:open="issue.open">
            <SheetContent
                class="w-full gap-0 overflow-y-auto sm:max-w-2xl"
                data-test="issue-letter-sheet"
            >
                <SheetHeader class="px-4 pt-5 pb-3">
                    <SheetTitle id="issued-title">{{
                        issue.replaces
                            ? `Replace ${issue.replacesReference}`
                            : 'Issue a letter'
                    }}</SheetTitle>
                    <SheetDescription class="sr-only">{{
                        issue.replaces
                            ? 'The new letter gets the next number, and the old one becomes void as replaced. Both are kept.'
                            : 'Check the preview, then issue. The letter gets the next number and cannot be edited.'
                    }}</SheetDescription>
                </SheetHeader>
                <form
                    id="letter-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    data-test="issue-sheet"
                    @submit.prevent="confirmIssue = true"
                >
                    <ErrorState v-if="failure" :message="failure" />
                    <!-- Owner, 10 Dec 2026 (side panels, A): the letter as it will be issued; it follows the form. -->
                    <div
                        class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        aria-live="polite"
                        data-test="issue-letter-band"
                    >
                        <p class="truncate text-base font-semibold">
                            {{ workerName || 'Choose a staff file' }}
                            <template v-if="chosenTemplate">
                                · {{ chosenTemplate.title }}</template
                            >
                        </p>
                        <p class="truncate text-[12.5px] text-white/85">
                            {{
                                chosenTemplate
                                    ? `Version ${chosenTemplate.version} · next number on issue`
                                    : 'Choose a template'
                            }}
                        </p>
                        <p class="mt-1 flex flex-wrap gap-1.5">
                            <span
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >{{
                                    issue.language === 'bm'
                                        ? 'Bahasa Melayu'
                                        : 'English'
                                }}</span
                            >
                            <span
                                v-if="issue.replaces"
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >Replaces {{ issue.replacesReference }}</span
                            >
                            <span
                                v-if="chosenTemplate?.hasDetails"
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >Takes a paragraph</span
                            >
                        </p>
                    </div>
                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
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
                            <span class="text-xs text-muted-foreground"
                                >Nobody issues a letter to themselves. A letter
                                to the Director or the HR Manager is issued only
                                by a Director.</span
                            >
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
                            <div class="grid gap-1">
                                <button
                                    v-for="t in activeTemplates.filter((x) =>
                                        templateOptions.some(
                                            (o) => o.value === x.id,
                                        ),
                                    )"
                                    :key="t.id"
                                    type="button"
                                    :class="rowClass(templateRow(t))"
                                    :aria-pressed="templateRow(t)"
                                    @click="issue.template = t.id"
                                >
                                    <span class="min-w-0 flex-1 text-left"
                                        ><span
                                            class="block"
                                            :class="
                                                templateRow(t)
                                                    ? 'font-semibold'
                                                    : 'font-medium'
                                            "
                                            >{{ t.title }}</span
                                        ><span
                                            class="text-xs text-muted-foreground"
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
                            </div>
                            <InputError :message="errors.template_id" />
                        </div>
                    </section>
                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <div
                            v-if="chosenTemplate?.hasDetails"
                            class="grid gap-1.5"
                        >
                            <Label for="issue-details"
                                >Paragraph for this letter *</Label
                            >
                            <textarea
                                id="issue-details"
                                v-model="issue.details"
                                rows="4"
                                maxlength="2000"
                                class="min-h-[72px] w-full rounded-[14px] border-0 bg-muted px-3.5 py-3 text-[13px] text-[#3a3a3c] focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none dark:text-foreground"
                                aria-describedby="issue-details-help"
                                :aria-invalid="
                                    errors.details ? 'true' : undefined
                                "
                            ></textarea>
                            <p
                                id="issue-details-help"
                                class="text-xs text-muted-foreground"
                            >
                                It fills {details} in the template. Plain text,
                                {{ issue.details.length }} of 2,000 characters.
                            </p>
                            <InputError :message="errors.details" />
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <div
                                role="group"
                                aria-label="Language"
                                class="relative inline-flex max-w-full items-center gap-0.5 rounded-full bg-muted p-1"
                            >
                                <SlidingPill />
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
                                        'shrink-0',
                                        issue.language === l.value
                                            ? 'text-foreground'
                                            : '',
                                    ]"
                                    @click="issue.language = l.value"
                                >
                                    {{ l.label }}
                                </button>
                            </div>
                            <button
                                type="button"
                                :class="[ghost, 'ml-auto']"
                                :disabled="
                                    !issue.worker ||
                                    !issue.template ||
                                    preview.busy
                                "
                                data-test="letter-preview"
                                @click="loadPreview"
                            >
                                {{ preview.busy ? 'Checking…' : 'Preview' }}
                            </button>
                        </div>
                        <InputError :message="errors.language" />
                    </section>
                    <p
                        v-if="preview.error"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ preview.error }}
                    </p>
                    <article
                        v-if="preview.text !== null"
                        aria-label="Letter preview"
                        class="relative flex w-full flex-col gap-3 rounded-md bg-card p-[40px_44px] text-[12.5px] text-[#1b1b1f] shadow-[0_12px_32px_rgba(0,0,0,0.12)] ring-1 ring-foreground/[0.06] max-sm:p-6 dark:text-foreground"
                        data-test="letter-preview-text"
                    >
                        <span
                            aria-hidden="true"
                            class="pointer-events-none absolute inset-x-0 top-[44%] -rotate-[24deg] text-center text-5xl font-bold tracking-[0.08em] text-brand/10"
                            >PREVIEW</span
                        >
                        <div class="font-bold underline">
                            {{ preview.title }}
                        </div>
                        <p
                            class="leading-[1.55] break-words whitespace-pre-wrap"
                        >
                            {{ preview.text }}
                        </p>
                        <span class="text-xs text-muted-foreground"
                            >The number replaces "……" when you issue.</span
                        >
                    </article>
                    <p
                        v-else
                        id="issue-needs-preview"
                        class="w-full rounded-md bg-muted px-6 py-10 text-center text-[13px] text-muted-foreground"
                    >
                        Preview the letter first.
                    </p>
                </form>
                <div
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                    data-test="issue-letter-foot"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="issue.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="letter-form"
                        class="min-h-11 flex-[2]"
                        :disabled="preview.text === null || issue.processing"
                        :aria-describedby="
                            preview.text === null
                                ? 'issue-needs-preview'
                                : undefined
                        "
                        data-test="letter-issue-save"
                    >
                        {{ issue.processing ? 'Issuing…' : 'Issue letter' }}
                    </Button>
                </div>
            </SheetContent>
        </Sheet>

        <!-- Templates (Director, HR Manager) -->
        <section
            v-if="shownTab === 'templates'"
            aria-labelledby="templates-title"
            class="mx-5 grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]"
            data-test="letter-templates"
        >
            <div :class="[card, 'flex min-w-0 flex-col gap-2 p-4']">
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
                <EmptyState
                    v-if="!letters.templates.length"
                    title="No templates yet."
                    description="Write the clinic's own wording in English and Malay."
                />
                <ul v-else class="flex flex-col gap-0.5">
                    <li
                        v-for="template in letters.templates"
                        :key="template.id"
                        :class="[
                            'flex min-h-11 flex-wrap items-center justify-between gap-3 rounded-xl px-2.5 py-2 transition-colors',
                            template.retired
                                ? ''
                                : 'cursor-pointer hover:bg-muted/60',
                        ]"
                        data-test="letter-template"
                        @click="
                            openRow(
                                $event,
                                template.retired
                                    ? null
                                    : () => startTemplate(template),
                            )
                        "
                    >
                        <div class="min-w-0">
                            <p class="font-medium break-words">
                                {{ template.title }}
                            </p>
                            <p class="text-xs text-muted-foreground">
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
            <HelpfulInfo
                about="KPJaya ships no letter wording. Have the clinic's adviser approve each template before real use."
                :tips="[
                    'A change is a new template version. Letters already issued keep their own text.',
                    'Retire a template to stop new letters from it.',
                ]"
            />
        </section>

        <OperationalConfirmDialog
            :open="confirmIssue"
            :title="
                issue.replaces ? 'Issue the replacement?' : 'Issue this letter?'
            "
            :description="`It gets the next number and cannot be edited.${issue.replaces ? ` ${issue.replacesReference} becomes void as replaced.` : ''}`"
            :hero="{
                label: 'Letter',
                value: preview.title,
                detail: `For ${workerName}`,
            }"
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
            description="It stays on record as void with its reason, and the number is never used again."
            :hero="{
                label: 'Letter',
                value: voiding?.reference,
                detail: `For ${voiding?.recipient ?? ''}`,
            }"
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
            description="Recorded once."
            :hero="{
                label: 'Letter',
                value: giving?.reference,
                detail: `For ${giving?.recipient ?? ''}`,
            }"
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

        <!-- Template sheet (owner, 10 Dec 2026: the Open shifts panel, with English and Malay tabs) -->
        <Sheet v-model:open="tpl.open">
            <SheetContent
                class="w-full gap-0 overflow-y-auto sm:max-w-lg"
                data-test="template-sheet"
            >
                <SheetHeader class="px-4 pt-5 pb-3">
                    <SheetTitle>{{
                        tpl.id ? 'Edit template' : 'New template'
                    }}</SheetTitle>
                    <SheetDescription class="sr-only"
                        >Each save is a new version. Letters already issued keep
                        their own text.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="template-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    @submit.prevent="saveTemplate"
                >
                    <ErrorState v-if="failure" :message="failure" />
                    <div
                        class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        aria-live="polite"
                        data-test="template-band"
                    >
                        <p class="truncate text-base font-semibold">
                            {{ tpl.title || 'Untitled template' }}
                        </p>
                        <p class="text-[12.5px] text-white/85">
                            Each save is a new version. Issued letters keep
                            their text.
                        </p>
                        <p v-if="tpl.type" class="mt-1 flex flex-wrap gap-1.5">
                            <span
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >{{ props.letters.types[tpl.type] }}</span
                            >
                            <span
                                v-if="detailsAllowed"
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >Takes a paragraph</span
                            >
                        </p>
                    </div>
                    <section
                        v-if="!tpl.id"
                        class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <p
                            id="tpl-type-label"
                            class="text-[12.5px] font-medium"
                        >
                            Kind of letter *
                        </p>
                        <div
                            class="relative grid grid-cols-2 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                            role="group"
                            aria-labelledby="tpl-type-label"
                            data-test="template-type"
                        >
                            <SlidingPill />
                            <Button
                                v-for="k in option(letters.types)"
                                :key="k.value"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="min-h-11 rounded-full sm:min-h-8"
                                :class="
                                    tpl.type === k.value
                                        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
                                        : 'text-muted-foreground'
                                "
                                :aria-pressed="tpl.type === k.value"
                                @click="tpl.type = k.value"
                                >{{ k.label }}</Button
                            >
                        </div>
                        <InputError :message="errors.type" />
                    </section>
                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <div
                            class="relative grid grid-cols-2 rounded-full bg-muted p-[3px]"
                            role="group"
                            aria-label="Language"
                            data-test="template-language"
                        >
                            <SlidingPill />
                            <Button
                                v-for="l in [
                                    { value: 'en', label: 'English' },
                                    { value: 'bm', label: 'Malay' },
                                ] as const"
                                :key="l.value"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="min-h-11 gap-1.5 rounded-full sm:min-h-8"
                                :class="
                                    tplLang === l.value
                                        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
                                        : 'text-muted-foreground'
                                "
                                :aria-pressed="tplLang === l.value"
                                @click="tplLang = l.value"
                                >{{ l.label
                                }}<template v-if="tplLangHasError(l.value)"
                                    ><span
                                        class="size-1.5 rounded-full bg-destructive"
                                        aria-hidden="true"
                                    ></span
                                    ><span class="sr-only"
                                        >(has a mistake)</span
                                    ></template
                                ></Button
                            >
                        </div>
                        <div
                            v-show="tplLang === 'en'"
                            class="flex flex-col gap-3"
                        >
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
                                <Label for="tpl-en">English text *</Label>
                                <textarea
                                    id="tpl-en"
                                    v-model="tpl.bodyEn"
                                    rows="10"
                                    maxlength="5000"
                                    :class="textareaClass"
                                    aria-describedby="tpl-fields-help"
                                    :aria-invalid="
                                        errors.body_en ? 'true' : undefined
                                    "
                                ></textarea>
                                <InputError :message="errors.body_en" />
                            </div>
                        </div>
                        <div
                            v-show="tplLang === 'bm'"
                            class="flex flex-col gap-3"
                        >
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
                            <div class="grid gap-1.5">
                                <Label for="tpl-bm">Malay text *</Label>
                                <textarea
                                    id="tpl-bm"
                                    v-model="tpl.bodyBm"
                                    rows="10"
                                    maxlength="5000"
                                    :class="textareaClass"
                                    aria-describedby="tpl-fields-help"
                                    :aria-invalid="
                                        errors.body_bm ? 'true' : undefined
                                    "
                                ></textarea>
                                <InputError :message="errors.body_bm" />
                            </div>
                        </div>
                        <p
                            id="tpl-fields-help"
                            class="text-xs text-muted-foreground"
                        >
                            Fields KPJaya fills: {{ fields }}.
                            <template v-if="detailsAllowed"
                                >{details} is the paragraph you write for each
                                letter.</template
                            ><template v-else
                                >{details} is only for warning and show-cause
                                letters.</template
                            >
                        </p>
                    </section>
                </form>
                <div
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                    data-test="template-foot"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="tpl.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="template-form"
                        class="min-h-11 flex-[2]"
                        :disabled="tpl.processing"
                        data-test="template-save"
                    >
                        {{ tpl.processing ? 'Saving…' : 'Save template' }}
                    </Button>
                </div>
            </SheetContent>
        </Sheet>

        <OperationalConfirmDialog
            :open="retiring !== null"
            title="Retire this template?"
            description="It can no longer be used to issue letters. Letters already issued are kept."
            :hero="{
                label: 'Letter template',
                value: retiring?.title,
                detail: 'In use',
            }"
            destructive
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
