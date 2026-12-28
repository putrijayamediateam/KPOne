<script setup lang="ts">
// HR-8 /hr/memos: memos to read (everyone) and the memo list with who has not read yet (Director, HR Manager).
// In KPJaya only: nothing is sent by email, push, SMS or WhatsApp.
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import InfoDisclosure from '@/components/hr/InfoDisclosure.vue';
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
import { useMemosPage } from '@/composables/hr/useMemosPage';
import type { MemosPageProps } from '@/composables/hr/useMemosPage';
import { formatDate } from '@/lib/presentation';

const props = defineProps<MemosPageProps>();

const {
    errors,
    failure,
    statusLabel,
    tabs,
    selectTab,
    shownTab,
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
} = useMemosPage(props);

// Clean Look: memos are a list with one memo open beside it. Selection is browser-only; reading, acknowledging,
// replacing and withdrawing use the same routes and dialogs. When the chosen memo is gone, the first one opens.
const selectedMyId = ref<string | number | null>(null);
const selectedMyList = computed(() => {
    const rows = props.memos.my ?? [];
    const chosen = rows.find((m) => m.id === selectedMyId.value) ?? rows[0];

    return chosen ? [chosen] : [];
});
// Layout B (owner, 9 Dec 2026): status pills over the list, the chosen memo in a blue card with its read count and
// actions, who hasn't read yet under it, and the write form in a sheet (opened by Write a memo or Replace).
type ManageFilter = 'published' | 'replaced' | 'withdrawn';
const manageFilter = ref<ManageFilter>('published');
const inManageFilter = (status: string, f: ManageFilter) =>
    f === 'published' ? status === 'open' || status === 'closed' : status === f;
const managePills = computed(() =>
    (
        [
            ['published', 'Published'],
            ['replaced', 'Replaced'],
            ['withdrawn', 'Withdrawn'],
        ] as [ManageFilter, string][]
    ).map(([value, label]) => ({
        value,
        label,
        count: (props.memos.manage?.memos ?? []).filter((m) =>
            inManageFilter(m.status, value),
        ).length,
    })),
);
const shownManaged = computed(() =>
    (props.memos.manage?.memos ?? []).filter((m) =>
        inManageFilter(m.status, manageFilter.value),
    ),
);
const selectedPublishedId = ref<string | number | null>(null);
const selectedPublishedList = computed(() => {
    const rows = shownManaged.value;
    const chosen =
        rows.find((m) => m.id === selectedPublishedId.value) ?? rows[0];

    return chosen ? [chosen] : [];
});
const readPercent = (m: { read: number; expected: number }) =>
    m.expected ? Math.round((m.read / m.expected) * 100) : 0;
const pillBadge =
    'rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold tabular-nums text-primary-foreground';
const blueCard =
    'rounded-[26px] bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]';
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
    'flex-none whitespace-nowrap rounded-full px-[9px] py-0.5 text-xs font-semibold';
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
    `flex min-h-[52px] w-full cursor-pointer items-center gap-2.5 rounded-xl px-2.5 py-1.5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${on ? 'row-chosen' : 'hover:bg-muted/60'}`;
const card = 'rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]';
const pill =
    'inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8';
const ghost =
    'inline-flex min-h-[38px] cursor-pointer items-center justify-center rounded-full bg-card px-3.5 text-[13px] font-semibold text-foreground ring-1 ring-foreground/[0.14] hover:bg-accent disabled:opacity-50 max-lg:min-h-11';
const tick =
    'min-h-[34px] cursor-pointer rounded-full px-3 text-[12.5px] font-semibold max-lg:min-h-11';
</script>

<template>
    <Head title="Memos" />
    <div
        class="flex min-w-0 flex-1 flex-col pt-4 text-[14px] leading-[1.45]"
        data-test="hr-memos"
    >
        <!-- Notices hub (owner, 9 Dec 2026): the same page header as Letters and Messages, so the hub tabs stay put. -->
        <PageHeader eyebrow="Human Capital" title="Memos" class="mx-5">
            <template v-if="tabs.length > 1" #actions>
                <nav
                    aria-label="Memo sections"
                    class="relative inline-flex max-w-full items-center gap-0.5 overflow-x-auto rounded-full bg-muted p-1 lg:flex-wrap"
                >
                    <SlidingPill remember="hr-memos-tabs" />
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
        <!-- Owner, 9 Dec 2026: the branch line sits right under the title; the hub tabs follow, as on Collect and close. -->
        <div class="mx-5 mt-3">
            <HrHubTabs hub="notices" current="memos" />
        </div>
        <div class="mx-5 mt-2 flex flex-wrap items-center gap-x-3 gap-y-1">
            <p class="text-[13px] text-muted-foreground">
                Nothing is sent by email or message: people see memos here.
            </p>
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
            class="mx-5 mt-4 grid items-start gap-4 pb-5 lg:grid-cols-[20rem_minmax(0,1fr)]"
            data-test="my-memos"
        >
            <div class="flex min-w-0 flex-col gap-4">
                <section
                    aria-labelledby="h-list"
                    :class="[card, 'flex flex-col gap-1 p-3']"
                >
                    <div class="flex items-center justify-between px-2 pb-1">
                        <h2
                            id="h-list"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Memos for you
                        </h2>
                        <span class="text-[12.5px] text-muted-foreground"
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
                                :class="
                                    rowClass(selectedMyList[0]?.id === m.id)
                                "
                                :aria-pressed="selectedMyList[0]?.id === m.id"
                                @click="selectedMyId = m.id"
                            >
                                <span class="min-w-0 flex-1 text-left"
                                    ><span
                                        class="block"
                                        :class="
                                            selectedMyList[0]?.id === m.id
                                                ? 'font-semibold'
                                                : 'font-medium'
                                        "
                                        >{{ m.title }}</span
                                    ><span class="text-xs text-muted-foreground"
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
                </section>
                <section :class="[card, 'flex flex-col gap-2 px-5 py-[18px]']">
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
            </div>

            <article
                v-for="memo in selectedMyList"
                :key="memo.id"
                :class="[blueCard, 'flex min-w-0 flex-col gap-3 p-5']"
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
                    <span :class="[chip, myChip(memo).tone, 'ml-auto']">{{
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
                    {{ memo.replacementWithdrawnOn }}; this memo applies again.
                </p>
                <p
                    v-if="memo.status === 'replaced' && !memo.acknowledgedOn"
                    class="text-sm"
                    data-test="memo-replaced"
                >
                    <template v-if="memo.replacedBy"
                        >This memo was replaced by a newer memo. Please read the
                        newer one.</template
                    ><template v-else
                        >This memo was replaced and no longer takes
                        reads.</template
                    >
                </p>
                <p
                    v-else-if="memo.status === 'closed' && !memo.acknowledgedOn"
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
                    class="max-w-[70ch] rounded-2xl bg-background/60 p-4 break-words whitespace-pre-wrap text-[#3a3a3c] dark:text-foreground"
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
                <div
                    class="flex flex-col gap-2 rounded-2xl bg-background/60 p-3"
                    aria-label="Your read"
                >
                    <div class="flex flex-wrap gap-x-5 gap-y-1">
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
                            class="flex min-h-9 items-center gap-2"
                        >
                            <span
                                class="flex size-6 flex-none items-center justify-center rounded-lg text-[13px] font-bold"
                                :class="
                                    step.on
                                        ? 'bg-success-wash text-success'
                                        : 'bg-card ring-1 ring-foreground/20'
                                "
                                >{{ step.on ? '✓' : '' }}</span
                            ><span class="text-sm">{{ step.k }}</span>
                        </div>
                    </div>
                    <span
                        v-if="
                            memo.status === 'open' &&
                            !memo.acknowledgedOn &&
                            !ready(memo)
                        "
                        :id="`hint-${memo.id}`"
                        class="text-xs text-muted-foreground"
                        >{{ hint(memo) }}</span
                    >
                    <button
                        v-if="memo.status === 'open' && !memo.acknowledgedOn"
                        type="button"
                        class="min-h-11 cursor-pointer self-start rounded-full bg-primary px-5 text-[14px] font-semibold text-primary-foreground disabled:opacity-50"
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
                </div>
            </article>
        </div>

        <!-- All memos (Director, HR Manager) -->
        <div
            v-if="memos.tab === 'manage' && memos.manage"
            class="mx-5 mt-4 flex min-w-0 flex-col gap-4 pb-5"
            data-test="manage-memos"
        >
            <div class="flex flex-wrap items-center gap-3">
                <div
                    class="relative inline-flex max-w-full items-center gap-0.5 overflow-x-auto rounded-full bg-muted p-1"
                    role="group"
                    aria-label="Show memos"
                    data-test="memo-filter"
                >
                    <SlidingPill />
                    <button
                        v-for="f in managePills"
                        :key="f.value"
                        type="button"
                        :class="[
                            pill,
                            'shrink-0 max-sm:px-2.5',
                            manageFilter === f.value
                                ? 'font-semibold text-foreground'
                                : '',
                        ]"
                        :aria-pressed="manageFilter === f.value"
                        @click="manageFilter = f.value"
                    >
                        {{ f.label }}
                        <span :class="pillBadge">{{ f.count }}</span>
                    </button>
                </div>
                <Button
                    v-if="memos.canPublish"
                    class="ml-auto max-lg:min-h-11"
                    data-test="memo-write-open"
                    @click="startPublish()"
                >
                    Write a memo
                </Button>
            </div>

            <div
                class="grid min-w-0 items-start gap-4 lg:grid-cols-[20rem_minmax(0,1fr)]"
            >
                <div class="flex min-w-0 flex-col gap-4">
                    <section
                        aria-labelledby="h-list"
                        :class="[card, 'flex flex-col gap-1 p-3']"
                    >
                        <div
                            class="flex items-center justify-between px-2 pb-1"
                        >
                            <h2
                                id="h-list"
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                Memos
                            </h2>
                            <span class="text-[12.5px] text-muted-foreground"
                                >newest first</span
                            >
                        </div>
                        <EmptyState
                            v-if="!(memos.manage.memos ?? []).length"
                            title="No memos yet."
                            description="Write a memo and choose who it is for."
                        />
                        <p
                            v-else-if="!shownManaged.length"
                            class="px-2 pb-2 text-sm text-muted-foreground"
                        >
                            No memos here.
                        </p>
                        <ul
                            v-else
                            class="flex flex-col gap-0.5"
                            data-test="managed-memo-list"
                            aria-label="Published memos"
                        >
                            <li v-for="m in shownManaged" :key="m.id">
                                <button
                                    type="button"
                                    :class="[
                                        rowClass(
                                            selectedPublishedList[0]?.id ===
                                                m.id,
                                        ),
                                        'flex-col items-stretch gap-1',
                                    ]"
                                    :aria-pressed="
                                        selectedPublishedList[0]?.id === m.id
                                    "
                                    @click="selectedPublishedId = m.id"
                                >
                                    <span class="flex items-start gap-2">
                                        <span
                                            class="min-w-0 flex-1 break-words"
                                            :class="
                                                selectedPublishedList[0]?.id ===
                                                m.id
                                                    ? 'font-semibold'
                                                    : 'font-medium'
                                            "
                                            >{{ m.title }}</span
                                        >
                                        <span
                                            :class="[
                                                chip,
                                                managedChip(m.status).tone,
                                            ]"
                                            >{{
                                                managedChip(m.status).text
                                            }}</span
                                        >
                                    </span>
                                    <span
                                        class="text-xs text-muted-foreground tabular-nums"
                                        >{{ m.publishedOn }} · {{ m.read }} of
                                        {{ m.expected }} read</span
                                    >
                                    <span
                                        class="block h-1 overflow-hidden rounded-full bg-foreground/10"
                                        aria-hidden="true"
                                        ><span
                                            class="block h-full rounded-full bg-primary"
                                            :style="{
                                                width: `${readPercent(m)}%`,
                                            }"
                                    /></span>
                                </button>
                            </li>
                        </ul>
                    </section>
                    <section
                        :class="[
                            card,
                            'flex flex-col gap-2 px-5 py-[18px] max-lg:hidden',
                        ]"
                    >
                        <InfoDisclosure title="How memos work">
                            <ul class="list-disc space-y-1 pl-5">
                                <li>
                                    A memo is never edited. A correction is a
                                    new memo that replaces the old one.
                                </li>
                                <li>
                                    Withdrawing a memo keeps every read already
                                    given.
                                </li>
                                <li>
                                    Nothing is sent by email or message: people
                                    see memos here.
                                </li>
                            </ul>
                        </InfoDisclosure>
                    </section>
                </div>

                <div class="flex min-w-0 flex-col gap-4">
                    <template
                        v-for="memo in selectedPublishedList"
                        :key="memo.id"
                    >
                        <article
                            :class="[blueCard, 'flex flex-col gap-3 p-5']"
                            :aria-labelledby="`manage-${memo.id}`"
                            data-test="managed-memo"
                        >
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs text-muted-foreground"
                                    >{{ memo.publishedOn }} by
                                    {{ memo.publishedBy
                                    }}<template v-if="memo.openUntil">
                                        · open until
                                        {{ memo.openUntil }}</template
                                    ><template v-if="memo.replacesTitle">
                                        · replaces "{{
                                            memo.replacesTitle
                                        }}"</template
                                    ></span
                                >
                                <span
                                    :class="[
                                        chip,
                                        managedChip(memo.status).tone,
                                        'ml-auto',
                                    ]"
                                    >{{ managedChip(memo.status).text }}</span
                                >
                            </div>
                            <h2
                                :id="`manage-${memo.id}`"
                                class="text-[21px] font-semibold tracking-[-0.02em] break-words"
                            >
                                {{ memo.title }}
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                For {{ memo.audienceLabel }}
                            </p>
                            <p
                                v-if="memo.replacementWithdrawnOn"
                                class="text-sm"
                                data-test="memo-applies-again"
                            >
                                Its replacement was withdrawn on
                                {{ memo.replacementWithdrawnOn }}; this memo
                                applies again.
                            </p>
                            <p
                                v-if="memo.status === 'withdrawn'"
                                class="rounded-xl bg-background/60 p-3 text-sm"
                                data-test="memo-withdrawn"
                            >
                                Withdrawn {{ memo.withdrawnOn }} by
                                {{ memo.withdrawnBy
                                }}<template v-if="memo.withdrawnReason">
                                    ({{ memo.withdrawnReason }})</template
                                >. {{ memo.read }} of {{ memo.expected }} had
                                read it; every read is kept.
                            </p>
                            <div v-else class="grid gap-1.5">
                                <span
                                    class="text-sm font-semibold tabular-nums"
                                    data-test="memo-count"
                                    >{{ memo.read }} of
                                    {{ memo.expected }} read</span
                                >
                                <span
                                    class="block h-1.5 overflow-hidden rounded-full bg-background/70"
                                    aria-hidden="true"
                                    ><span
                                        class="block h-full rounded-full bg-primary"
                                        :style="{
                                            width: `${readPercent(memo)}%`,
                                        }"
                                /></span>
                            </div>
                            <div
                                v-if="bodies[memo.id] !== undefined"
                                class="max-w-[70ch] rounded-2xl bg-background/60 p-4 break-words whitespace-pre-wrap text-[#3a3a3c] dark:text-foreground"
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
                            <div
                                v-if="memo.status !== 'withdrawn'"
                                class="flex flex-wrap items-center gap-2"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-[38px] cursor-pointer items-center justify-center rounded-full bg-primary px-4 text-[13px] font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50 max-lg:min-h-11"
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
                                    :class="[ghost, 'text-destructive']"
                                    @click="askWithdraw(memo)"
                                >
                                    Withdraw
                                </button>
                            </div>
                        </article>
                        <section
                            v-if="memo.status !== 'withdrawn'"
                            :class="[card, 'flex flex-col gap-1 p-4']"
                            :aria-labelledby="`notyet-${memo.id}`"
                        >
                            <div class="flex flex-wrap items-center gap-2 px-1">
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
                                <span :class="pillBadge">{{
                                    memo.notYet.length
                                }}</span>
                            </div>
                            <p
                                v-if="memo.status === 'replaced'"
                                class="px-1 text-sm"
                                data-test="memo-replaced-note"
                            >
                                Replaced by "{{ memo.replacedByTitle }}". The
                                people below are asked to read the newer memo.
                            </p>
                            <p
                                v-if="!memo.notYet.length"
                                class="px-1 py-2 text-sm text-muted-foreground"
                            >
                                Everyone expected now has read it.
                            </p>
                            <ul
                                v-else
                                class="grid gap-x-4 sm:grid-cols-2"
                                data-test="memo-not-yet"
                            >
                                <li
                                    v-for="p in memo.notYet"
                                    :key="p.name + p.role"
                                    class="flex min-h-11 min-w-0 flex-col justify-center border-b border-foreground/5 px-1 py-1.5"
                                >
                                    <span class="font-medium break-words">{{
                                        p.name
                                    }}</span>
                                    <span class="text-xs text-muted-foreground"
                                        >{{ p.role
                                        }}<template v-if="p.branch">
                                            · {{ p.branch }}</template
                                        ></span
                                    >
                                </li>
                            </ul>
                        </section>
                    </template>
                </div>
            </div>
        </div>

        <!-- Write a memo (or replace one) in a sheet. -->
        <Sheet v-model:open="form.open">
            <SheetContent
                class="w-full gap-0 overflow-y-auto sm:max-w-2xl"
                data-test="memo-write-sheet"
            >
                <SheetHeader class="px-4 pt-5 pb-3">
                    <SheetTitle id="h-write">{{
                        form.replaces ? 'Replace a memo' : 'Write a memo'
                    }}</SheetTitle>
                    <SheetDescription class="sr-only"
                        >A published memo cannot be edited. To correct it,
                        publish a new memo that replaces it.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="memo-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    data-test="memo-sheet"
                    @submit.prevent="confirmPublish = true"
                >
                    <ErrorState v-if="failure" :message="failure" />
                    <!-- Owner, 10 Dec 2026 (side panels, A): the memo as it will be published; it follows the form. -->
                    <div
                        class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        aria-live="polite"
                        data-test="memo-band"
                    >
                        <p class="truncate text-base font-semibold">
                            {{ form.title || 'Untitled memo' }}
                        </p>
                        <p
                            class="text-[12.5px] text-white/85"
                            role="status"
                            data-test="memo-audience-count"
                        >
                            Who will see this:
                            <span class="font-semibold text-white"
                                >{{ audienceWords }}{{ aboutWords }}</span
                            >
                        </p>
                        <p
                            v-if="form.openUntil || form.replaces || form.file"
                            class="mt-1 flex flex-wrap gap-1.5"
                        >
                            <span
                                v-if="form.openUntil"
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >Open until
                                {{ formatDate(form.openUntil) }}</span
                            >
                            <span
                                v-if="form.replaces"
                                class="max-w-full truncate rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >Replaces
                                {{
                                    replaceOptions.find(
                                        (r) => r.value === form.replaces,
                                    )?.label
                                }}</span
                            >
                            <span
                                v-if="form.file"
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >PDF attached</span
                            >
                        </p>
                    </div>
                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <div class="grid gap-1.5">
                            <Label for="memo-title">Title *</Label>
                            <Input
                                id="memo-title"
                                v-model="form.title"
                                maxlength="120"
                                class="min-h-11 rounded-[14px] border-0 bg-card"
                                aria-describedby="memo-title-help"
                                :aria-invalid="!!errors.title"
                            />
                            <p
                                id="memo-title-help"
                                class="text-xs text-muted-foreground"
                            >
                                Don't put a staff member's name, health or pay
                                in the title.
                            </p>
                            <InputError :message="errors.title" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="memo-body">Memo *</Label>
                            <textarea
                                id="memo-body"
                                v-model="form.body"
                                rows="4"
                                :maxlength="memos.options.maxBody"
                                class="w-full rounded-[14px] border-0 bg-card px-3.5 py-3 text-[13px] shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none aria-[invalid=true]:border-destructive"
                                aria-describedby="memo-body-help"
                                :aria-invalid="errors.body ? 'true' : undefined"
                            ></textarea>
                            <p
                                id="memo-body-help"
                                class="text-xs text-muted-foreground"
                            >
                                Plain text, {{ form.body.length }} of
                                {{ memos.options.maxBody }} characters.
                            </p>
                            <InputError :message="errors.body" />
                        </div>
                    </section>
                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <div class="grid gap-1.5">
                            <span class="text-[13px] font-medium"
                                >Branches
                                <span class="font-normal text-muted-foreground"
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
                                            : 'bg-card text-foreground',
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
                                <span class="font-normal text-muted-foreground"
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
                                            : 'bg-card text-foreground',
                                    ]"
                                    @click="
                                        toggleIn(form.roles, String(r.value))
                                    "
                                >
                                    {{ r.label }}
                                </button>
                            </div>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            Branch and role ticked together means both must
                            match.
                        </p>
                        <InputError :message="errors.audience" />
                    </section>
                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <div class="grid gap-3 [&>*]:min-w-0">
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
                                class="text-xs text-muted-foreground"
                            >
                                PDF only, up to {{ memos.options.maxMb }} MB.
                                People open it before they can mark the memo as
                                read.
                            </p>
                            <InputError :message="errors.file" />
                        </div>
                    </section>
                </form>
                <div
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                    data-test="memo-foot"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="form.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="memo-form"
                        class="min-h-11 flex-[2]"
                        :disabled="form.processing"
                        data-test="memo-save"
                    >
                        {{ form.processing ? 'Publishing…' : 'Publish memo' }}
                    </Button>
                </div>
            </SheetContent>
        </Sheet>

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

        <OperationalConfirmDialog
            :open="withdrawing !== null"
            title="Withdraw this memo?"
            description="Staff will no longer see it in their memos, and it takes no new reads. Every read already given is kept. It cannot come back; publish a new memo instead."
            :hero="{
                label: 'Memo',
                value: withdrawing?.title,
                detail: `Published to ${withdrawing?.audienceLabel ?? ''}`,
            }"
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
