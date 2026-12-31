<script setup lang="ts">
// HR-10a /hr/letters (look of the HR prototype, 31 Dec 2026): your own letters (everyone with a staff file) and issued letters and templates (Director, HR
// Manager). Letters are printed and signed by hand; nothing is sent by email or message.
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import ConductHead from '@/components/hr/conduct/ConductHead.vue';
import ConductHero from '@/components/hr/conduct/ConductHero.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import LetterForm from '@/components/hr/notices/LetterForm.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyTable from '@/components/hr/policies/PolicyTable.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import StepLine from '@/components/hr/StepLine.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import { useLettersPage } from '@/composables/hr/useLettersPage';
import type {
    LetterRow,
    LettersPageProps,
} from '@/composables/hr/useLettersPage';
import { openRow } from '@/composables/useRowLink';
import {
    dots,
    HR_CARD,
    HR_CHIP,
    HR_H2,
    HR_LINK,
    HR_NOTE,
    HR_ROW,
    HR_TABLE,
} from '@/lib/hr-ui';

const props = defineProps<LettersPageProps>();
const page = useLettersPage(props);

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
    issue,
    startIssue,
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
} = page;

const mine = computed(() => shownTab.value === 'mine');
type Status = 'waiting' | 'given' | 'closed';
const statusOf = (l: LetterRow): Status =>
    l.status !== 'current' ? 'closed' : l.givenOn ? 'given' : 'waiting';
const withStatus = (s: string) =>
    props.letters.issued.filter((l) => statusOf(l) === s);
const count = (n: number) => `${n} letter${n === 1 ? '' : 's'}`;
const summary = computed(() =>
    mine.value
        ? {
              label: 'Your letters',
              headline: props.letters.mine.length
                  ? count(props.letters.mine.length)
                  : 'No letters yet',
              tiles: [],
          }
        : {
              label: 'Letters to staff',
              headline: !props.letters.issued.length
                  ? 'No letters yet'
                  : withStatus('waiting').length
                    ? `${count(withStatus('waiting').length)} not given yet`
                    : 'All letters given',
              tiles: [
                  { label: 'Given', value: withStatus('given').length },
                  {
                      label: 'Void or replaced',
                      value: withStatus('closed').length,
                  },
              ],
          },
);
const filter = ref('all');
const filters = computed(() => [
    { value: 'all', label: 'All', count: props.letters.issued.length },
    ...(
        [
            ['waiting', 'Not given yet'],
            ['given', 'Given'],
            ['closed', 'Void or replaced'],
        ] as const
    ).map(([value, label]) => ({
        value,
        label,
        count: withStatus(value).length,
        due: value === 'waiting' && withStatus(value).length > 0,
    })),
]);
const shown = computed(() =>
    filter.value === 'all' ? props.letters.issued : withStatus(filter.value),
);
const chip = (l: LetterRow) =>
    l.status === 'current'
        ? l.givenOn
            ? { text: 'Given', look: HR_CHIP.green }
            : { text: 'Not given yet', look: HR_CHIP.amber }
        : { text: statusLabel[l.status], look: HR_CHIP.grey };

// One letter at a time, in a pop-up; a letter just issued opens by itself, ready to print.
const chosen = ref('');
watch(
    issuedLetter,
    (id) => {
        if (id) {
            chosen.value = id;
        }
    },
    { immediate: true },
);
const current = computed(() =>
    mine.value
        ? undefined
        : props.letters.issued.find((l) => l.id === chosen.value),
);
// The letter steps aside for the form or the question it opens.
const aside = computed(
    () => issue.open || voiding.value !== null || giving.value !== null,
);
const close = (open: boolean) => {
    if (!open && !aside.value) {
        chosen.value = '';
    }
};
const ON_BLUE =
    'mt-2 inline-flex w-fit rounded-full bg-white/20 px-2.5 py-0.5 text-[12.5px] font-semibold';
const editingTemplate = computed(() =>
    props.letters.templates.find((t) => t.id === tpl.id),
);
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
    <Head :title="shownTab === 'templates' ? 'HR Policies' : 'Letters'" />
    <!-- Letter templates (Director, HR Manager), a page of HR Policies -->
    <template v-if="shownTab === 'templates'">
        <HrPolicies section="letters" />
        <div
            class="flex min-w-0 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
            data-test="letter-templates"
        >
            <ErrorState
                v-if="failure && !tpl.open && !retiring"
                :message="failure"
            />
            <PolicyCard
                title="Templates"
                sub="Have the clinic's adviser approve each template before real use."
            >
                <template #actions
                    ><Button
                        class="min-h-11 sm:min-h-9"
                        data-test="template-new"
                        @click="startTemplate()"
                        >New template</Button
                    ></template
                >
                <EmptyState
                    v-if="!letters.templates.length"
                    title="No templates yet."
                    description="Write the clinic's own wording in English and Malay."
                />
                <PolicyTable
                    v-else
                    caption="Letter templates"
                    stack
                    :heads="['Template', 'Kind of letter', 'Version', '']"
                    :widths="['w-[42%]', '', '', 'w-24']"
                >
                    <tr
                        v-for="template in letters.templates"
                        :key="template.id"
                        :class="
                            template.retired
                                ? ''
                                : 'cursor-pointer hover:bg-muted/60'
                        "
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
                        <th scope="row">{{ template.title }}</th>
                        <td>
                            {{ template.typeLabel }}
                        </td>
                        <td data-label="Version" class="tabular-nums">
                            {{ template.version }}
                        </td>
                        <td>
                            <span v-if="template.retired" :class="HR_CHIP.grey"
                                >Retired</span
                            >
                            <Button
                                v-else
                                type="button"
                                variant="outline"
                                :class="HR_ROW"
                                :aria-label="`Edit ${template.title}`"
                                @click="startTemplate(template)"
                            >
                                Edit
                            </Button>
                        </td>
                    </tr>
                </PolicyTable>
            </PolicyCard>
        </div>
        <HrFormDialog
            v-model:open="tpl.open"
            :title="tpl.id ? 'Edit template' : 'New template'"
            description="Each save is a new version. Letters already issued keep their own text."
            :hero="{
                label: 'Letter template',
                value: tpl.title || 'Untitled template',
                detail:
                    [
                        tpl.type && props.letters.types[tpl.type],
                        detailsAllowed && 'Takes a paragraph',
                    ]
                        .filter(Boolean)
                        .join(' · ') || undefined,
            }"
            width="sm:max-w-[680px]"
            data-test="template-sheet"
        >
            <form
                id="template-form"
                class="flex flex-col gap-3"
                @submit.prevent="saveTemplate"
            >
                <ErrorState v-if="failure" :message="failure" />
                <section v-if="!tpl.id" class="flex flex-col gap-1.5">
                    <p id="tpl-type-label" class="text-[12.5px] font-medium">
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
                <section class="flex flex-col gap-3">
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
                    <div v-show="tplLang === 'en'" class="flex flex-col gap-3">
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
                    <div v-show="tplLang === 'bm'" class="flex flex-col gap-3">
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
            <template v-if="editingTemplate" #more>
                <button
                    type="button"
                    :class="HR_LINK.red"
                    @click="
                        askRetire(editingTemplate);
                        tpl.open = false;
                    "
                >
                    Retire this template
                </button>
            </template>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="tpl.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="template-form"
                    :disabled="tpl.processing"
                    data-test="template-save"
                >
                    {{ tpl.processing ? 'Saving…' : 'Save template' }}
                </Button>
            </template></HrFormDialog
        >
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
    </template>
    <template v-else>
        <ConductHead title="Letters" hub="notices" current="letters">
            Printed, signed by hand and given in person. Nothing is sent.
            <template v-if="letters.canIssue" #actions>
                <div class="flex flex-wrap gap-2">
                    <Button
                        variant="outline"
                        class="min-h-11 rounded-full sm:min-h-9"
                        data-test="appointment-letter-open"
                        @click="startIssue(null, true)"
                        >Appointment letter</Button
                    >
                    <Button
                        class="min-h-11 rounded-full sm:min-h-9"
                        :disabled="!activeTemplates.length"
                        :aria-describedby="
                            activeTemplates.length ? undefined : 'no-templates'
                        "
                        data-test="letter-issue-open"
                        @click="startIssue()"
                        >Issue a letter</Button
                    >
                </div>
            </template>
        </ConductHead>
        <div
            class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5 lg:px-7"
            data-test="hr-letters"
        >
            <ErrorState
                v-if="failure && !aside && !chosen"
                :message="failure"
            />
            <ConductHero v-bind="summary" />
            <p
                v-if="letters.canIssue && !activeTemplates.length"
                id="no-templates"
                :class="HR_NOTE"
            >
                No letter templates yet.
                <Link
                    href="/hr/letters?tab=templates"
                    class="font-semibold text-primary hover:underline"
                    >Add a template in HR Policies</Link
                >
            </p>
            <section
                :class="[HR_CARD, 'flex min-w-0 flex-col gap-3 p-[18px]']"
                aria-labelledby="letters-title"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="letters-title" :class="HR_H2">
                        {{ mine ? 'My letters' : 'Issued letters' }}
                    </h2>
                    <PolicyTabs
                        v-if="tabs.length > 1"
                        :model-value="shownTab"
                        :options="tabs"
                        label="Letter sections"
                        remember="hr-letters-tabs"
                        data-test="letter-tabs"
                        @update:model-value="selectTab"
                    />
                </div>

                <!-- My letters -->
                <template v-if="mine">
                    <EmptyState
                        v-if="!letters.mine.length"
                        title="No letters for you."
                        description="When HR issues a letter to you, it appears here."
                    />
                    <OperationalTable
                        v-else
                        label="My letters"
                        :columns="4"
                        fit
                        min-width="560px"
                        :class="HR_TABLE"
                        data-test="my-letters"
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Letter</th>
                                <th scope="col">Issued</th>
                                <th scope="col">Status</th>
                                <th scope="col">
                                    <span class="sr-only">Action</span>
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="letter in letters.mine"
                                :key="letter.id"
                                class="cursor-pointer"
                                data-test="my-letter"
                                @click="openRow($event, letterUrl(letter.id))"
                            >
                                <td>
                                    <span class="font-semibold break-words">{{
                                        letter.title
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground tabular-nums"
                                        >{{
                                            dots(
                                                letter.reference,
                                                letter.replacedBy &&
                                                    `replaced by ${letter.replacedBy}`,
                                            )
                                        }}</span
                                    >
                                </td>
                                <td>{{ letter.issuedOn }}</td>
                                <td>
                                    <span :class="chip(letter).look">{{
                                        chip(letter).text
                                    }}</span>
                                    <span
                                        v-if="letter.givenOn"
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ letter.givenOn }}</span
                                    >
                                </td>
                                <td class="text-right">
                                    <Button
                                        as-child
                                        variant="outline"
                                        :class="HR_ROW"
                                    >
                                        <Link
                                            :href="letterUrl(letter.id)"
                                            :aria-label="`Open ${letter.title}, ${letter.reference}`"
                                            >Open</Link
                                        >
                                    </Button>
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </template>

                <!-- Issued letters (Director, HR Manager) -->
                <template v-else>
                    <PolicyTabs
                        v-if="letters.issued.length"
                        v-model="filter"
                        :options="filters"
                        label="Letter status"
                        remember="hr-letters-status"
                        data-test="issued-filter"
                    />
                    <EmptyState
                        v-if="!letters.issued.length"
                        title="No letters issued yet."
                        description="Issue a letter and it appears here."
                    />
                    <p
                        v-else-if="!shown.length"
                        class="py-3 text-[13px] text-muted-foreground"
                    >
                        No letters with this status.
                    </p>
                    <OperationalTable
                        v-else
                        label="Issued letters"
                        :columns="5"
                        fit
                        min-width="680px"
                        :class="HR_TABLE"
                        data-test="issued-letters"
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Staff</th>
                                <th scope="col">Reference</th>
                                <th scope="col">Issued</th>
                                <th scope="col">Status</th>
                                <th scope="col">
                                    <span class="sr-only">Action</span>
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="letter in shown"
                                :key="letter.id"
                                class="cursor-pointer"
                                :class="letter.id === chosen && 'row-chosen'"
                                data-test="issued-letter"
                                @click="chosen = letter.id"
                            >
                                <td>
                                    <span class="font-semibold break-words">{{
                                        letter.recipient
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ letter.title }}</span
                                    >
                                </td>
                                <td class="tabular-nums">
                                    {{ letter.reference }}
                                </td>
                                <td>
                                    {{ letter.issuedOn }}
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >by {{ letter.issuedBy }}</span
                                    >
                                </td>
                                <td>
                                    <span :class="chip(letter).look">{{
                                        chip(letter).text
                                    }}</span>
                                </td>
                                <td class="text-right">
                                    <Button
                                        variant="outline"
                                        :class="HR_ROW"
                                        :aria-label="`View ${letter.reference}`"
                                        @click.stop="chosen = letter.id"
                                        >View</Button
                                    >
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </template>
            </section>
        </div>

        <!-- An issued letter -->
        <template v-for="letter in current ? [current] : []" :key="letter.id">
            <HrFormDialog
                :open="!aside"
                title="Letter"
                :hero="{
                    label: dots(letter.reference, letter.recipient),
                    value: letter.title,
                    detail: dots(
                        letter.language,
                        `issued ${letter.issuedOn} by ${letter.issuedBy}`,
                    ),
                }"
                data-test="letter-card"
                @update:open="close"
            >
                <template #hero
                    ><span :class="ON_BLUE" data-test="letter-given-state">{{
                        chip(letter).text
                    }}</span></template
                >
                <template v-if="failure || letter.status === 'current'" #top>
                    <ErrorState v-if="failure" :message="failure" />
                    <StepLine
                        v-if="letter.status === 'current'"
                        :steps="[
                            { name: 'Issued', when: letter.issuedOn },
                            { name: 'Given to staff', when: letter.givenOn },
                        ]"
                        :at="letter.givenOn ? 2 : 1"
                    />
                </template>
                <p v-if="letter.replacedBy" :class="HR_NOTE">
                    Replaced by {{ letter.replacedBy }}.
                </p>
                <p v-else-if="letter.voidReason" :class="HR_NOTE">
                    Void: {{ letter.voidReason }}
                </p>
                <p v-if="letter.refusal" :class="HR_NOTE">
                    {{ letter.refusal }}
                </p>
                <p
                    v-else-if="letter.status === 'current'"
                    class="text-[13px] text-muted-foreground"
                >
                    {{
                        letter.givenOn
                            ? 'This letter was given to the staff member.'
                            : 'Print the letter, sign it and give it by hand, then record the date.'
                    }}
                </p>
                <template
                    v-if="!letter.refusal && letter.status === 'current'"
                    #more
                >
                    <button
                        v-if="
                            letter.type === 'appointment' ||
                            activeTemplates.length
                        "
                        type="button"
                        :class="HR_LINK.blue"
                        data-test="letter-replace"
                        @click="startIssue(letter)"
                    >
                        Replace
                    </button>
                    <button
                        type="button"
                        :class="HR_LINK.red"
                        data-test="letter-void"
                        @click="askVoid(letter)"
                    >
                        Void
                    </button>
                </template>
                <template #foot>
                    <Button variant="outline" @click="close(false)"
                        >Close</Button
                    >
                    <template v-if="!letter.refusal">
                        <Button
                            v-if="
                                letter.status === 'current' && !letter.givenOn
                            "
                            variant="outline"
                            data-test="letter-given"
                            @click="askGiven(letter)"
                            >Record given</Button
                        >
                        <Button as-child>
                            <Link :href="letterUrl(letter.id)"
                                >Open to print</Link
                            >
                        </Button>
                    </template>
                </template>
            </HrFormDialog>
        </template>

        <LetterForm v-if="letters.canIssue" :letters="letters" :page="page" />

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
                <Label id="void-reason-label">Reason *</Label>
                <OperationalSelect
                    :model-value="voidReason"
                    :options="option(letters.voidReasons)"
                    label="Reason"
                    labelledby="void-reason-label"
                    placeholder="Select a reason"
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
    </template>
</template>
