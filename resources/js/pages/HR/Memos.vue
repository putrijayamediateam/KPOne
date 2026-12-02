<script setup lang="ts">
// HR-8 /hr/memos: memos to read (everyone) and the memo list with who has not read yet (Director, HR Manager).
// In KPOne only: nothing is sent by email, push, SMS or WhatsApp.
import { Head } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import InfoDisclosure from '@/components/hr/InfoDisclosure.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { useMemosPage } from '@/composables/hr/useMemosPage';
import type { MemosPageProps } from '@/composables/hr/useMemosPage';

const props = defineProps<MemosPageProps>();

const {
    errors,
    failure,
    statusLabel,
    tabs,
    selectTab,
    bodies,
    opening,
    openError,
    pdfUrl,
    openMemo,
    hideBody,
    markPdfOpened,
    ready,
    hint,
    ack,
    acknowledge,
    form,
    fileInput,
    fileStatus,
    startPublish,
    onFile,
    replaceOptions,
    audienceWords,
    peopleWords,
    peopleKnown,
    confirmPublish,
    sendForm,
    withdrawing,
    withdrawReason,
    withdrawBusy,
    askWithdraw,
    withdraw,
    published,
    withdrawn,
} = useMemosPage(props);

// Clean Look: memos are a list with one memo open beside it. Selection is browser-only; reading, acknowledging,
// replacing and withdrawing use the same routes and dialogs. When the chosen memo is gone, the first one opens.
const selectedMyId = ref<string | number | null>(null);
const selectedMyList = computed(() => {
    const rows = props.memos.my ?? [];
    const chosen = rows.find((m) => m.id === selectedMyId.value) ?? rows[0];

    return chosen ? [chosen] : [];
});
const selectedPublishedId = ref<string | number | null>(null);
const selectedPublishedList = computed(() => {
    const rows = published.value;
    const chosen =
        rows.find((m) => m.id === selectedPublishedId.value) ?? rows[0];

    return chosen ? [chosen] : [];
});

// Demo port: the write form is a card in the right column, ready on the All memos tab (it reset itself after a publish).
onMounted(() => {
    if (props.memos.tab === 'manage' && props.memos.canPublish) {
        startPublish();
    }
});
// While the server count loads, nothing is said about the number of people (no "checking…" text on the page).
const aboutWords = computed(() =>
    peopleKnown.value ? ` (about ${peopleWords.value})` : '',
);
const toggleIn = (list: string[], value: string) => {
    const at = list.indexOf(value);

    if (at === -1) {
        list.push(value);
    } else {
        list.splice(at, 1);
    }
};

const chip =
    'flex-none whitespace-nowrap rounded-full px-[9px] py-0.5 text-[11.5px] font-semibold';
const TONE = {
    ok: 'bg-success-wash text-success',
    info: 'bg-info-wash text-info',
    mute: 'bg-background text-muted-foreground',
    bad: 'bg-background text-destructive',
} as const;
const myChip = (m: { status: string; acknowledgedOn: string | null }) =>
    m.acknowledgedOn
        ? { text: 'Read', tone: TONE.ok }
        : m.status === 'open'
          ? { text: 'To read', tone: TONE.bad }
          : {
                text: statusLabel[m.status as keyof typeof statusLabel],
                tone: m.status === 'replaced' ? TONE.info : TONE.mute,
            };
const managedChip = (status: string) =>
    status === 'open'
        ? { text: 'Published', tone: TONE.ok }
        : {
              text: statusLabel[status as keyof typeof statusLabel],
              tone: status === 'replaced' ? TONE.info : TONE.mute,
          };
const rowClass = (on: boolean) =>
    `flex min-h-[52px] w-full items-center gap-2.5 rounded-[14px] px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${on ? 'bg-background shadow-[inset_3px_0_0_#007aff,inset_0_0_0_1px_rgba(0,0,0,0.12)]' : 'hover:bg-accent'}`;
const card = 'rounded-[14px] bg-card shadow-card ring-1 ring-foreground/[0.04]';
const pill =
    'inline-flex min-h-8 items-center gap-1.5 rounded-full px-3 text-[12.5px] max-lg:min-h-11';
const ghost =
    'inline-flex min-h-[38px] cursor-pointer items-center justify-center rounded-full bg-card px-3.5 text-[13px] font-semibold text-foreground ring-1 ring-foreground/[0.14] hover:bg-accent disabled:opacity-50 max-lg:min-h-11';
const tick =
    'min-h-[34px] cursor-pointer rounded-full px-3 text-[12.5px] font-semibold max-lg:min-h-11';
</script>

<template>
    <Head title="Memos" />
    <div
        class="flex min-w-0 flex-1 flex-col text-[14px] leading-[1.45]"
        data-test="hr-memos"
    >
        <header
            class="flex flex-wrap items-center gap-3 border-b border-foreground/5 bg-background/80 px-7 py-3.5 backdrop-blur max-sm:px-4"
        >
            <div class="text-[13px] text-muted-foreground">Human Capital</div>
            <span aria-hidden="true" class="text-[#c7c7cc]">/</span>
            <h1 class="text-[13px] font-semibold">Memos</h1>
            <nav
                v-if="tabs.length > 1"
                aria-label="Memo sections"
                class="ml-3 flex gap-0.5 rounded-full bg-[#e9e9ee] p-[3px] dark:bg-muted"
            >
                <button
                    v-for="t in tabs"
                    :key="t.value"
                    type="button"
                    :aria-pressed="memos.tab === t.value"
                    :class="[
                        pill,
                        memos.tab === t.value
                            ? 'bg-card font-semibold text-foreground shadow-[0_1px_2px_rgba(0,0,0,0.1)]'
                            : 'font-medium text-muted-foreground',
                    ]"
                    @click="selectTab(t.value)"
                >
                    {{ t.label }}
                </button>
            </nav>
            <span class="ml-auto text-[12.5px] text-[#86868b]"
                >Nothing is sent by email or message: people see memos
                here.</span
            >
        </header>

        <div class="flex flex-col gap-1 px-5 pt-3">
            <SyntheticNote />
        </div>

        <ErrorState
            v-if="failure && !form.open && !withdrawing"
            class="mx-5 mt-3"
            :message="failure"
        />

        <!-- My memos -->
        <div
            v-if="memos.tab === 'my' && memos.my"
            class="grid items-start gap-4 px-5 pt-4 pb-5 xl:grid-cols-[300px_minmax(0,1fr)_340px]"
            data-test="my-memos"
        >
            <aside
                aria-labelledby="h-list"
                :class="[card, 'flex flex-col gap-0.5 px-3 py-4']"
            >
                <div class="flex items-center justify-between px-2 pb-2">
                    <h2
                        id="h-list"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Memos for you
                    </h2>
                    <span class="text-[12.5px] text-[#86868b]"
                        >newest first</span
                    >
                </div>
                <EmptyState
                    v-if="!memos.my.length"
                    title="No memos for you."
                    description="When HR publishes a memo for you, it appears here."
                />
                <ul
                    v-else
                    class="flex flex-col gap-0.5"
                    data-test="my-memo-list"
                    aria-label="Memos for you"
                >
                    <li v-for="m in memos.my" :key="m.id">
                        <button
                            type="button"
                            :class="rowClass(selectedMyList[0]?.id === m.id)"
                            :aria-pressed="selectedMyList[0]?.id === m.id"
                            @click="selectedMyId = m.id"
                        >
                            <span class="min-w-0 flex-1 text-left"
                                ><span class="block font-medium">{{
                                    m.title
                                }}</span
                                ><span class="text-xs text-[#86868b]"
                                    >{{ m.publishedOn }} · from
                                    {{ m.publishedBy }}</span
                                ></span
                            >
                            <span :class="[chip, myChip(m).tone]">{{
                                myChip(m).text
                            }}</span>
                        </button>
                    </li>
                </ul>
            </aside>

            <main class="flex min-w-0 flex-col gap-3.5">
                <article
                    v-for="memo in selectedMyList"
                    :key="memo.id"
                    :class="[card, 'flex flex-col gap-2.5 px-[22px] py-5']"
                    :aria-labelledby="`memo-${memo.id}`"
                    data-test="memo-card"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs text-muted-foreground"
                            >{{ memo.publishedBy }} · {{ memo.publishedOn
                            }}<template v-if="memo.openUntil">
                                · open until {{ memo.openUntil }}</template
                            ></span
                        >
                        <span :class="[chip, myChip(memo).tone]">{{
                            myChip(memo).text
                        }}</span>
                    </div>
                    <h2
                        :id="`memo-${memo.id}`"
                        class="text-[21px] font-semibold tracking-[-0.02em] break-words"
                    >
                        {{ memo.title }}
                    </h2>
                    <p
                        v-if="memo.replacementWithdrawnOn"
                        class="text-sm"
                        data-test="memo-applies-again"
                    >
                        Its replacement was withdrawn on
                        {{ memo.replacementWithdrawnOn }}; this memo applies
                        again.
                    </p>
                    <p
                        v-if="
                            memo.status === 'replaced' && !memo.acknowledgedOn
                        "
                        class="text-sm"
                        data-test="memo-replaced"
                    >
                        <template v-if="memo.replacedBy"
                            >This memo was replaced by a newer memo. Please read
                            the newer one.</template
                        ><template v-else
                            >This memo was replaced and no longer takes
                            reads.</template
                        >
                    </p>
                    <p
                        v-else-if="
                            memo.status === 'closed' && !memo.acknowledgedOn
                        "
                        class="text-sm text-muted-foreground"
                        data-test="memo-closed"
                    >
                        This memo is closed. It no longer takes new reads.
                    </p>
                    <p
                        v-if="memo.acknowledgedOn"
                        class="text-sm text-muted-foreground"
                    >
                        You read this on {{ memo.acknowledgedOn }}.
                    </p>
                    <div
                        v-if="bodies[memo.id] !== undefined"
                        class="max-w-[70ch] break-words whitespace-pre-wrap text-[#3a3a3c]"
                        data-test="memo-body"
                    >
                        {{ bodies[memo.id] }}
                    </div>
                    <p
                        v-if="openError[memo.id]"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ openError[memo.id] }}
                    </p>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            :class="ghost"
                            :disabled="opening === memo.id"
                            :aria-label="`${bodies[memo.id] === undefined ? 'Open' : 'Reload'} ${memo.title}`"
                            data-test="memo-open"
                            @click="openMemo(memo, true)"
                        >
                            {{
                                opening === memo.id
                                    ? 'Opening…'
                                    : bodies[memo.id] === undefined
                                      ? 'Open'
                                      : 'Open again'
                            }}
                        </button>
                        <button
                            v-if="bodies[memo.id] !== undefined"
                            type="button"
                            :class="ghost"
                            @click="hideBody(memo.id)"
                        >
                            Hide
                        </button>
                        <a
                            v-if="memo.hasPdf"
                            :href="pdfUrl(memo.id)"
                            :class="ghost"
                            :aria-label="`Open the PDF of ${memo.title}`"
                            data-test="memo-pdf"
                            @click="markPdfOpened(memo.id)"
                            >Open the PDF</a
                        >
                    </div>
                </article>
                <section
                    v-if="memos.my.length"
                    :class="[card, 'flex flex-col gap-2 px-5 py-[18px]']"
                >
                    <InfoDisclosure
                        title="How reading works"
                        data-test="memo-how-reading-works"
                    >
                        <ul class="list-disc space-y-1 pl-5">
                            <li>
                                Open a memo to read it. Opening is recorded.
                                Then press I have read this.
                            </li>
                            <li>
                                A memo is never edited. A correction is a new
                                memo that replaces the old one.
                            </li>
                            <li>Withdrawing a memo keeps every read.</li>
                            <li>
                                Nothing is sent by email or message: people see
                                it here.
                            </li>
                        </ul>
                    </InfoDisclosure>
                </section>
            </main>

            <aside class="flex min-w-0 flex-col gap-3.5">
                <template v-for="memo in selectedMyList" :key="memo.id">
                    <section :class="[card, 'flex flex-col gap-2.5 p-[18px]']">
                        <h2
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Your read
                        </h2>
                        <div
                            v-for="step in [
                                {
                                    k: 'Memo opened',
                                    on:
                                        memo.opened ||
                                        bodies[memo.id] !== undefined,
                                },
                                {
                                    k: 'PDF opened',
                                    on: memo.pdfOpened || !memo.hasPdf,
                                },
                                {
                                    k: 'I have read this',
                                    on: !!memo.acknowledgedOn,
                                },
                            ]"
                            :key="step.k"
                            class="flex min-h-10 items-center gap-2.5"
                        >
                            <span
                                class="flex size-6 flex-none items-center justify-center rounded-lg text-[13px] font-bold"
                                :class="
                                    step.on
                                        ? 'bg-success-wash text-success'
                                        : 'bg-card ring-1 ring-foreground/20'
                                "
                                >{{ step.on ? '✓' : '' }}</span
                            ><span class="flex-1">{{ step.k }}</span>
                        </div>
                        <span
                            v-if="
                                memo.status === 'open' &&
                                !memo.acknowledgedOn &&
                                !ready(memo)
                            "
                            :id="`hint-${memo.id}`"
                            class="text-xs text-[#86868b]"
                            >{{ hint(memo) }}</span
                        >
                    </section>
                    <button
                        v-if="memo.status === 'open' && !memo.acknowledgedOn"
                        type="button"
                        class="min-h-12 cursor-pointer rounded-full bg-primary text-[15px] font-semibold text-primary-foreground disabled:opacity-50"
                        :disabled="
                            !ready(memo) ||
                            (ack.processing && ack.id === memo.id)
                        "
                        :aria-describedby="
                            ready(memo) ? undefined : `hint-${memo.id}`
                        "
                        data-test="memo-acknowledge"
                        @click="acknowledge(memo)"
                    >
                        {{
                            ack.processing && ack.id === memo.id
                                ? 'Saving…'
                                : 'I have read this'
                        }}
                    </button>
                </template>
            </aside>
        </div>

        <!-- All memos (Director, HR Manager) -->
        <div
            v-if="memos.tab === 'manage' && memos.manage"
            class="grid items-start gap-4 px-5 pt-4 pb-5 xl:grid-cols-[300px_minmax(0,1fr)_340px]"
            data-test="manage-memos"
        >
            <aside
                aria-labelledby="h-list"
                :class="[card, 'flex flex-col gap-0.5 px-3 py-4']"
            >
                <div class="flex items-center justify-between px-2 pb-2">
                    <h2
                        id="h-list"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Published memos
                    </h2>
                    <span class="text-[12.5px] text-[#86868b]"
                        >newest first</span
                    >
                </div>
                <EmptyState
                    v-if="!published.length"
                    title="No memos yet."
                    description="Write a memo and choose who it is for."
                />
                <ul
                    v-else
                    class="flex flex-col gap-0.5"
                    data-test="managed-memo-list"
                    aria-label="Published memos"
                >
                    <li v-for="m in published" :key="m.id">
                        <button
                            type="button"
                            :class="
                                rowClass(selectedPublishedList[0]?.id === m.id)
                            "
                            :aria-pressed="
                                selectedPublishedList[0]?.id === m.id
                            "
                            @click="selectedPublishedId = m.id"
                        >
                            <span class="min-w-0 flex-1 text-left"
                                ><span class="block font-medium">{{
                                    m.title
                                }}</span
                                ><span class="text-xs text-[#86868b]"
                                    >{{ m.publishedOn }} ·
                                    {{ m.audienceLabel }} · {{ m.read }} of
                                    {{ m.expected }} read</span
                                ></span
                            >
                            <span :class="[chip, managedChip(m.status).tone]">{{
                                managedChip(m.status).text
                            }}</span>
                        </button>
                    </li>
                </ul>
            </aside>

            <main class="flex min-w-0 flex-col gap-3.5">
                <template v-for="memo in selectedPublishedList" :key="memo.id">
                    <article
                        :class="[card, 'flex flex-col gap-2.5 px-[22px] py-5']"
                        :aria-labelledby="`manage-${memo.id}`"
                        data-test="managed-memo"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs text-muted-foreground"
                                >{{ memo.publishedOn }} by {{ memo.publishedBy
                                }}<template v-if="memo.openUntil">
                                    · open until {{ memo.openUntil }}</template
                                ><template v-if="memo.replacesTitle">
                                    · replaces "{{
                                        memo.replacesTitle
                                    }}"</template
                                ></span
                            >
                            <span
                                :class="[chip, managedChip(memo.status).tone]"
                                >{{ managedChip(memo.status).text }}</span
                            >
                        </div>
                        <h2
                            :id="`manage-${memo.id}`"
                            class="text-[21px] font-semibold tracking-[-0.02em] break-words"
                        >
                            {{ memo.title }}
                        </h2>
                        <p
                            v-if="memo.replacementWithdrawnOn"
                            class="text-sm"
                            data-test="memo-applies-again"
                        >
                            Its replacement was withdrawn on
                            {{ memo.replacementWithdrawnOn }}; this memo applies
                            again.
                        </p>
                        <div
                            v-if="bodies[memo.id] !== undefined"
                            class="max-w-[70ch] break-words whitespace-pre-wrap text-[#3a3a3c]"
                            data-test="memo-body"
                        >
                            {{ bodies[memo.id] }}
                        </div>
                        <p
                            v-if="openError[memo.id]"
                            class="text-sm text-destructive"
                            role="alert"
                        >
                            {{ openError[memo.id] }}
                        </p>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                :class="ghost"
                                :disabled="opening === memo.id"
                                @click="openMemo(memo, false)"
                            >
                                Open
                            </button>
                            <a
                                v-if="memo.hasPdf"
                                :href="pdfUrl(memo.id)"
                                :class="ghost"
                                :aria-label="`Open the PDF of ${memo.title}`"
                                >Open the PDF</a
                            >
                            <span class="text-[12.5px] text-[#86868b]"
                                >For {{ memo.audienceLabel }}</span
                            >
                        </div>
                    </article>
                    <section
                        :class="[
                            card,
                            'flex flex-col gap-0.5 px-3.5 pt-4 pb-2.5',
                        ]"
                        :aria-labelledby="`notyet-${memo.id}`"
                    >
                        <div
                            class="mx-1.5 mb-2 flex flex-wrap items-center gap-2.5"
                        >
                            <h3
                                :id="`notyet-${memo.id}`"
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                Who hasn't read yet<template
                                    v-if="memo.status === 'replaced'"
                                >
                                    (replaced memo)</template
                                >
                            </h3>
                            <span
                                class="text-[12.5px] text-[#86868b] tabular-nums"
                                data-test="memo-count"
                                >{{ memo.read }} of {{ memo.expected }} expected
                                now have read</span
                            >
                            <span class="ml-auto flex gap-1.5">
                                <button
                                    v-if="
                                        memo.status === 'open' ||
                                        memo.status === 'closed'
                                    "
                                    type="button"
                                    :class="ghost"
                                    data-test="memo-replace"
                                    @click="startPublish(memo.id)"
                                >
                                    Replace with a new memo
                                </button>
                                <button
                                    type="button"
                                    class="min-h-[38px] cursor-pointer rounded-full px-2.5 text-[12.5px] font-semibold text-muted-foreground max-lg:min-h-11"
                                    @click="askWithdraw(memo)"
                                >
                                    Withdraw
                                </button>
                            </span>
                        </div>
                        <p
                            v-if="memo.status === 'replaced'"
                            class="px-2.5 pb-1 text-sm"
                            data-test="memo-replaced-note"
                        >
                            Replaced by "{{ memo.replacedByTitle }}". The people
                            below are asked to read the newer memo.
                        </p>
                        <p
                            v-if="!memo.notYet.length"
                            class="px-2.5 py-3 text-sm text-muted-foreground"
                        >
                            Everyone expected now has read it.
                        </p>
                        <ul
                            v-else
                            class="flex flex-col"
                            data-test="memo-not-yet"
                        >
                            <li
                                v-for="p in memo.notYet"
                                :key="p.name + p.role"
                                class="flex min-h-11 items-center gap-3 border-b border-background px-2.5 py-1"
                            >
                                <span class="min-w-0 flex-1"
                                    ><span class="block font-medium">{{
                                        p.name
                                    }}</span
                                    ><span class="text-xs text-[#86868b]"
                                        >{{ p.role
                                        }}<template v-if="p.branch">
                                            · {{ p.branch }}</template
                                        ></span
                                    ></span
                                >
                                <span
                                    class="text-[12.5px] text-muted-foreground"
                                    >Published {{ p.publishedOn }}</span
                                >
                            </li>
                        </ul>
                    </section>
                </template>
                <section
                    v-if="withdrawn.length"
                    aria-labelledby="withdrawn-title"
                    :class="[card, 'flex flex-col gap-2 px-5 py-4']"
                >
                    <h2 id="withdrawn-title" class="text-[15px] font-semibold">
                        Withdrawn
                    </h2>
                    <ul class="flex flex-col divide-y text-sm">
                        <li
                            v-for="memo in withdrawn"
                            :key="memo.id"
                            class="py-3"
                        >
                            {{ memo.title }} · withdrawn
                            {{ memo.withdrawnOn }} by {{ memo.withdrawnBy
                            }}<template v-if="memo.withdrawnReason">
                                ({{ memo.withdrawnReason }})</template
                            >. {{ memo.read }} of {{ memo.expected }} had read
                            it; every read is kept.
                        </li>
                    </ul>
                </section>
            </main>

            <aside class="flex min-w-0 flex-col gap-3.5">
                <form
                    id="memo-form"
                    class="flex flex-col gap-3.5"
                    data-test="memo-sheet"
                    @submit.prevent="confirmPublish = true"
                >
                    <section
                        aria-labelledby="h-write"
                        :class="[card, 'flex flex-col gap-3 p-[18px]']"
                    >
                        <h2
                            id="h-write"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Write a memo
                        </h2>
                        <p class="text-xs text-[#86868b]">
                            A published memo cannot be edited. To correct it,
                            publish a new memo that replaces it.
                        </p>
                        <ErrorState v-if="failure" :message="failure" />
                        <div class="grid gap-1.5">
                            <Label for="memo-title">Title *</Label>
                            <Input
                                id="memo-title"
                                v-model="form.title"
                                maxlength="120"
                                class="min-h-11 rounded-[14px] border-0 bg-background"
                                aria-describedby="memo-title-help"
                                :aria-invalid="!!errors.title"
                            />
                            <p
                                id="memo-title-help"
                                class="text-xs text-[#86868b]"
                            >
                                Don't put a staff member's name, health or pay
                                in the title.
                            </p>
                            <InputError :message="errors.title" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="memo-body"
                                >Memo *
                                <span class="font-normal text-[#86868b]"
                                    >· plain text, up to
                                    {{ memos.options.maxBody }} characters</span
                                ></Label
                            >
                            <textarea
                                id="memo-body"
                                v-model="form.body"
                                rows="4"
                                :maxlength="memos.options.maxBody"
                                class="w-full rounded-[14px] border-0 bg-background px-3.5 py-3 text-[13px] shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none aria-[invalid=true]:border-destructive"
                                aria-describedby="memo-body-help"
                                :aria-invalid="errors.body ? 'true' : undefined"
                            ></textarea>
                            <p
                                id="memo-body-help"
                                class="text-xs text-[#86868b]"
                            >
                                Plain text, {{ form.body.length }} of
                                {{ memos.options.maxBody }} characters.
                            </p>
                            <InputError :message="errors.body" />
                        </div>
                        <div class="grid gap-1.5">
                            <span class="text-[13px] font-medium"
                                >Branches
                                <span class="font-normal text-[#86868b]"
                                    >· none ticked = all</span
                                ></span
                            >
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="b in memos.options.branches"
                                    :key="b.value"
                                    type="button"
                                    :aria-pressed="
                                        form.branches.includes(String(b.value))
                                    "
                                    :class="[
                                        tick,
                                        form.branches.includes(String(b.value))
                                            ? 'bg-primary text-primary-foreground'
                                            : 'bg-background text-[#3a3a3c]',
                                    ]"
                                    @click="
                                        toggleIn(form.branches, String(b.value))
                                    "
                                >
                                    {{ b.label }}
                                </button>
                            </div>
                        </div>
                        <div class="grid gap-1.5">
                            <span class="text-[13px] font-medium"
                                >Roles
                                <span class="font-normal text-[#86868b]"
                                    >· none ticked = all</span
                                ></span
                            >
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="r in memos.options.roles"
                                    :key="r.value"
                                    type="button"
                                    :aria-pressed="
                                        form.roles.includes(String(r.value))
                                    "
                                    :class="[
                                        tick,
                                        form.roles.includes(String(r.value))
                                            ? 'bg-primary text-primary-foreground'
                                            : 'bg-background text-[#3a3a3c]',
                                    ]"
                                    @click="
                                        toggleIn(form.roles, String(r.value))
                                    "
                                >
                                    {{ r.label }}
                                </button>
                            </div>
                        </div>
                        <div class="grid gap-2.5 [&>*]:min-w-0">
                            <div class="grid gap-1.5">
                                <Label for="memo-until">Open until</Label>
                                <div
                                    class="max-lg:[&_button]:min-h-11 max-lg:[&_input]:min-h-11"
                                >
                                    <DateField
                                        id="memo-until"
                                        v-model="form.openUntil"
                                        :min="memos.options.today"
                                        :aria-invalid="!!errors.open_until"
                                    />
                                </div>
                                <InputError :message="errors.open_until" />
                            </div>
                            <div class="grid gap-1.5">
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
                                ref="fileInput"
                                accept="application/pdf"
                                label="Choose PDF"
                                :status="fileStatus"
                                status-id="memo-file-name"
                                aria-describedby="memo-file-help"
                                @change="onFile"
                            />
                            <p
                                id="memo-file-help"
                                class="text-xs text-[#86868b]"
                            >
                                PDF only, up to {{ memos.options.maxMb }} MB.
                                People open it before they can mark the memo as
                                read.
                            </p>
                            <InputError :message="errors.file" />
                        </div>
                        <div
                            class="rounded-[14px] bg-[#f8f8fa] px-3 py-2.5 text-[13px] dark:bg-muted/60"
                            role="status"
                            data-test="memo-audience-count"
                        >
                            Who will see this:
                            <span class="font-semibold"
                                >{{ audienceWords }}{{ aboutWords }}</span
                            ><span class="block text-xs text-[#86868b]"
                                >Branch and role ticked together means both must
                                match.</span
                            >
                        </div>
                        <InputError :message="errors.audience" />
                    </section>
                    <button
                        type="submit"
                        class="min-h-12 cursor-pointer rounded-full bg-primary text-[15px] font-semibold text-primary-foreground disabled:opacity-50"
                        :disabled="form.processing"
                        data-test="memo-save"
                    >
                        {{ form.processing ? 'Publishing…' : 'Publish memo' }}
                    </button>
                </form>
            </aside>
        </div>

        <OperationalConfirmDialog
            :open="confirmPublish"
            title="Publish this memo?"
            :description="`${form.title}. It goes to ${audienceWords}${aboutWords}. A published memo cannot be edited; to correct it you publish a new memo that replaces it.`"
            confirm-label="Publish memo"
            processing-label="Publishing…"
            :processing="form.processing"
            @update:open="(v: boolean) => (confirmPublish = v)"
            @confirm="sendForm"
        />

        <OperationalConfirmDialog
            :open="withdrawing !== null"
            title="Withdraw this memo?"
            :description="
                withdrawing
                    ? `${withdrawing.title}. Staff will no longer see it in their memos, and it takes no new reads. Every read already given is kept. It cannot come back; publish a new memo instead.`
                    : ''
            "
            destructive
            confirm-label="Withdraw"
            processing-label="Withdrawing…"
            :processing="withdrawBusy"
            :error="failure"
            @update:open="(v: boolean) => !v && (withdrawing = null)"
            @confirm="withdraw"
        >
            <div v-if="withdrawing" class="grid gap-1.5 px-1 pt-2">
                <Label id="withdraw-reason-label">Why *</Label>
                <OperationalSelect
                    :model-value="withdrawReason"
                    :options="memos.options.withdrawReasons"
                    label="Why"
                    labelledby="withdraw-reason-label"
                    placeholder="Choose a reason"
                    trigger-class="max-lg:min-h-11"
                    @update:model-value="(v) => (withdrawReason = String(v))"
                />
                <InputError :message="errors.reason" />
            </div>
        </OperationalConfirmDialog>
    </div>
</template>
