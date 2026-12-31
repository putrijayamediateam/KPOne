<script setup lang="ts">
// HR-8 /hr/memos (look of the HR prototype, 31 Dec 2026): memos to read (everyone) and every memo with who has not read
// it yet (Director, HR Manager). In KPJaya only: nothing is sent by email, push, SMS or WhatsApp.
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ConductHead from '@/components/hr/conduct/ConductHead.vue';
import ConductHero from '@/components/hr/conduct/ConductHero.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import MemoForm from '@/components/hr/notices/MemoForm.vue';
import NotYetList from '@/components/hr/notices/NotYetList.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import StepLine from '@/components/hr/StepLine.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import { useMemosPage } from '@/composables/hr/useMemosPage';
import type {
    ManagedMemo,
    MemosPageProps,
    MyMemo,
} from '@/composables/hr/useMemosPage';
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

const props = defineProps<MemosPageProps>();
const page = useMemosPage(props);
const {
    errors,
    failure,
    statusLabel,
    tabs,
    selectTab,
    shownTab,
    toRead,
    bodies,
    opening,
    openError,
    pdfUrl,
    openMemo,
    markPdfOpened,
    memoOpened,
    pdfOpened,
    ready,
    hint,
    ack,
    acknowledge,
    form,
    startPublish,
    confirmPublish,
    withdrawing,
    withdrawReason,
    withdrawBusy,
    askWithdraw,
    withdraw,
} = page;

const mine = computed(() => props.memos.tab === 'my');
const all = computed(() => props.memos.manage?.memos ?? []);
const withStatus = (s: string) => all.value.filter((m) => m.status === s);
const count = (n: number, one: string) => `${n} ${one}${n === 1 ? '' : 's'}`;
const summary = computed(() =>
    mine.value
        ? {
              label: 'Your memos',
              headline: toRead.value
                  ? `${count(toRead.value, 'memo')} to read`
                  : 'All memos read',
              tiles: [],
          }
        : {
              label: 'Memos to staff',
              headline: count(withStatus('open').length, 'open memo'),
              tiles: [
                  {
                      label: 'Reads pending',
                      value: withStatus('open').reduce(
                          (sum, m) => sum + m.notYet.length,
                          0,
                      ),
                  },
                  { label: 'Closed', value: withStatus('closed').length },
              ],
          },
);

// The status pills over every memo.
const filter = ref('all');
const filters = computed(() => [
    { value: 'all', label: 'All', count: all.value.length },
    ...(['open', 'closed', 'replaced', 'withdrawn'] as const).map((s) => ({
        value: s,
        label: statusLabel[s],
        count: withStatus(s).length,
    })),
]);
const shown = computed(() =>
    filter.value === 'all' ? all.value : withStatus(filter.value),
);
const chip = (m: MyMemo | ManagedMemo) => {
    if ('acknowledgedOn' in m) {
        return m.acknowledgedOn
            ? { text: 'Read', look: HR_CHIP.green }
            : m.status === 'open'
              ? { text: 'To read', look: HR_CHIP.amber }
              : { text: statusLabel[m.status], look: HR_CHIP.grey };
    }

    return {
        text: statusLabel[m.status],
        look: m.status === 'open' ? HR_CHIP.green : HR_CHIP.grey,
    };
};

const audience = (m: ManagedMemo) =>
    `For ${m.audienceLabel === 'All staff' ? 'all staff' : m.audienceLabel}`;

// One memo at a time, in a pop-up. Opening one of your own asks the server for its text, which records the open; a
// manager's own open is recorded only when they press Memo.
const chosen = ref('');
const myMemo = computed(() =>
    mine.value ? props.memos.my?.find((m) => m.id === chosen.value) : undefined,
);
const managed = computed(() =>
    mine.value ? undefined : all.value.find((m) => m.id === chosen.value),
);
const part = ref('reads');
const view = (m: MyMemo | ManagedMemo) => {
    chosen.value = m.id;
    part.value = 'reads';

    if (mine.value && bodies.value[m.id] === undefined) {
        void openMemo(m, true);
    }
};
const showPart = (value: string) => {
    part.value = value;

    if (
        value === 'memo' &&
        managed.value &&
        bodies.value[managed.value.id] === undefined
    ) {
        void openMemo(managed.value, false);
    }
};
const steps = (m: MyMemo) => [
    { name: 'Memo opened' },
    ...(m.hasPdf ? [{ name: 'PDF opened' }] : []),
    { name: 'I have read this', when: m.acknowledgedOn },
];
const at = (m: MyMemo) =>
    m.acknowledgedOn
        ? steps(m).length
        : !memoOpened(m)
          ? 0
          : !pdfOpened(m)
            ? 1
            : steps(m).length - 1;
// The memo steps aside for the form or the question it opens.
const aside = computed(
    () => form.open || confirmPublish.value || withdrawing.value !== null,
);
const close = (open: boolean) => {
    if (!open && !aside.value) {
        chosen.value = '';
    }
};
const TEXT = 'text-[14px] leading-relaxed break-words whitespace-pre-wrap';
const ON_BLUE =
    'mt-2 inline-flex w-fit rounded-full bg-white/20 px-2.5 py-0.5 text-[12.5px] font-semibold';
</script>

<template>
    <Head title="Memos" />
    <ConductHead title="Memos" hub="notices" current="memos">
        Nothing is sent by email or message: people see memos here.
        <template #actions>
            <Button
                v-if="memos.canPublish"
                class="min-h-11 rounded-full sm:min-h-9"
                data-test="memo-write-open"
                @click="startPublish()"
                >Write a memo</Button
            >
        </template>
    </ConductHead>
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5 lg:px-7"
        data-test="hr-memos"
    >
        <ErrorState v-if="failure && !aside && !chosen" :message="failure" />
        <ConductHero v-bind="summary" />
        <section
            :class="[HR_CARD, 'flex min-w-0 flex-col gap-3 p-[18px]']"
            aria-labelledby="memos-title"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="memos-title" :class="HR_H2">
                        {{ mine ? 'My memos' : 'All memos' }}
                    </h2>
                    <p class="text-[13px] text-muted-foreground">
                        Select a row to view the memo.
                    </p>
                </div>
                <PolicyTabs
                    v-if="tabs.length > 1"
                    :model-value="shownTab"
                    :options="tabs"
                    label="Memo sections"
                    remember="hr-memos-tabs"
                    data-test="memo-tabs"
                    @update:model-value="selectTab"
                />
            </div>

            <!-- My memos -->
            <template v-if="mine">
                <EmptyState
                    v-if="!memos.my?.length"
                    title="No memos for you."
                    description="When HR publishes a memo for you, it appears here."
                />
                <OperationalTable
                    v-else
                    label="My memos"
                    :columns="4"
                    fit
                    min-width="560px"
                    :class="HR_TABLE"
                    data-test="my-memo-list"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Memo</th>
                            <th scope="col">Published</th>
                            <th scope="col">Status</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="m in memos.my"
                            :key="m.id"
                            class="cursor-pointer"
                            :class="m.id === chosen && 'row-chosen'"
                            @click="view(m)"
                        >
                            <td class="font-semibold break-words">
                                {{ m.title }}
                            </td>
                            <td>
                                {{ m.publishedOn }}
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >by {{ m.publishedBy }}</span
                                >
                            </td>
                            <td>
                                <span :class="chip(m).look">{{
                                    chip(m).text
                                }}</span>
                            </td>
                            <td class="text-right">
                                <Button
                                    variant="outline"
                                    :class="HR_ROW"
                                    :aria-label="`${chip(m).text === 'To read' ? 'Read' : 'View'} ${m.title}`"
                                    @click.stop="view(m)"
                                    >{{
                                        chip(m).text === 'To read'
                                            ? 'Read'
                                            : 'View'
                                    }}</Button
                                >
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </template>

            <!-- All memos (Director, HR Manager) -->
            <template v-else>
                <PolicyTabs
                    v-if="all.length"
                    v-model="filter"
                    :options="filters"
                    label="Memo status"
                    remember="hr-memos-status"
                    data-test="memo-filter"
                />
                <EmptyState
                    v-if="!all.length"
                    title="No memos yet."
                    description="Write a memo and choose who it is for."
                />
                <p
                    v-else-if="!shown.length"
                    class="py-3 text-[13px] text-muted-foreground"
                >
                    No memos with this status.
                </p>
                <OperationalTable
                    v-else
                    label="All memos"
                    :columns="5"
                    fit
                    min-width="680px"
                    :class="HR_TABLE"
                    data-test="managed-memo-list"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Memo</th>
                            <th scope="col">Published</th>
                            <th scope="col">Read</th>
                            <th scope="col">Status</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="memo in shown"
                            :key="memo.id"
                            class="cursor-pointer"
                            :class="memo.id === chosen && 'row-chosen'"
                            @click="view(memo)"
                        >
                            <td>
                                <span class="font-semibold break-words">{{
                                    memo.title
                                }}</span>
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{ audience(memo) }}</span
                                >
                            </td>
                            <td>{{ memo.publishedOn }}</td>
                            <td class="tabular-nums">
                                {{ memo.read }} of {{ memo.expected }} read
                            </td>
                            <td>
                                <span :class="chip(memo).look">{{
                                    chip(memo).text
                                }}</span>
                            </td>
                            <td class="text-right">
                                <Button
                                    variant="outline"
                                    :class="HR_ROW"
                                    :aria-label="`View ${memo.title}`"
                                    @click.stop="view(memo)"
                                    >View</Button
                                >
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </template>
        </section>
    </div>

    <!-- A memo to read -->
    <template v-for="memo in myMemo ? [myMemo] : []" :key="memo.id">
        <HrFormDialog
            :open="!aside"
            title="Memo"
            :hero="{
                label: dots(`From ${memo.publishedBy}`, memo.publishedOn),
                value: memo.title,
                detail: memo.openUntil && `Open until ${memo.openUntil}`,
            }"
            data-test="memo-card"
            @update:open="close"
        >
            <template #hero
                ><span :class="ON_BLUE">{{ chip(memo).text }}</span></template
            >
            <template #top>
                <ErrorState v-if="failure" :message="failure" />
                <StepLine
                    v-if="memo.status === 'open' || memo.acknowledgedOn"
                    :steps="steps(memo)"
                    :at="at(memo)"
                />
            </template>
            <p
                v-if="memo.replacementWithdrawnOn"
                :class="HR_NOTE"
                data-test="memo-applies-again"
            >
                Its replacement was withdrawn on
                {{ memo.replacementWithdrawnOn }}; this memo applies again.
            </p>
            <p
                v-if="memo.status === 'replaced' && !memo.acknowledgedOn"
                :class="HR_NOTE"
                data-test="memo-replaced"
            >
                <template v-if="memo.replacedBy"
                    >This memo was replaced by a newer memo. Please read the
                    newer one.</template
                ><template v-else
                    >This memo was replaced and no longer takes reads.</template
                >
            </p>
            <p
                v-else-if="memo.status === 'closed' && !memo.acknowledgedOn"
                :class="HR_NOTE"
                data-test="memo-closed"
            >
                This memo is closed. It no longer takes new reads.
            </p>
            <p
                v-if="bodies[memo.id] !== undefined"
                :class="TEXT"
                data-test="memo-body"
            >
                {{ bodies[memo.id] }}
            </p>
            <div
                v-else-if="opening !== memo.id"
                class="flex flex-col items-start gap-2"
            >
                <p
                    v-if="openError[memo.id]"
                    class="text-sm text-destructive"
                    role="alert"
                >
                    {{ openError[memo.id] }}
                </p>
                <Button
                    variant="outline"
                    :class="HR_ROW"
                    data-test="memo-open"
                    @click="openMemo(memo, true)"
                    >Try again</Button
                >
            </div>
            <p v-else class="text-[13px] text-muted-foreground" role="status">
                Opening…
            </p>
            <span
                v-if="
                    memo.status === 'open' &&
                    !memo.acknowledgedOn &&
                    memoOpened(memo) &&
                    !ready(memo)
                "
                :id="`hint-${memo.id}`"
                :class="HR_NOTE"
                >{{ hint(memo) }}</span
            >
            <template #foot>
                <Button variant="outline" @click="close(false)">Close</Button>
                <Button v-if="memo.hasPdf" as-child variant="outline">
                    <a
                        :href="pdfUrl(memo.id)"
                        target="_blank"
                        rel="noopener"
                        data-test="memo-pdf"
                        @click="markPdfOpened(memo.id)"
                        >Open the PDF</a
                    >
                </Button>
                <Button
                    v-if="memo.status === 'open' && !memo.acknowledgedOn"
                    :disabled="!ready(memo) || ack.processing"
                    :aria-describedby="
                        ready(memo) ? undefined : `hint-${memo.id}`
                    "
                    data-test="memo-acknowledge"
                    @click="acknowledge(memo)"
                    >{{
                        ack.processing ? 'Saving…' : 'I have read this'
                    }}</Button
                >
            </template>
        </HrFormDialog>
    </template>

    <!-- A memo and its reads (Director, HR Manager) -->
    <template v-for="memo in managed ? [managed] : []" :key="memo.id">
        <HrFormDialog
            :open="!aside"
            title="Memo"
            :hero="{
                label: audience(memo),
                value: memo.title,
                detail: dots(
                    `${memo.publishedOn} by ${memo.publishedBy}`,
                    memo.openUntil && `open until ${memo.openUntil}`,
                    memo.replacesTitle && `replaces ${memo.replacesTitle}`,
                ),
            }"
            width="sm:max-w-[680px]"
            data-test="managed-memo"
            @update:open="close"
        >
            <template #hero
                ><span :class="ON_BLUE" data-test="memo-count"
                    >{{ chip(memo).text }} · {{ memo.read }} of
                    {{ memo.expected }} read</span
                ></template
            >
            <template #top>
                <ErrorState v-if="failure" :message="failure" />
                <PolicyTabs
                    :model-value="part"
                    :options="[
                        {
                            value: 'reads',
                            label: 'Not read yet',
                            count: memo.notYet.length,
                        },
                        { value: 'memo', label: 'Memo' },
                    ]"
                    label="Memo"
                    remember="hr-memo-part"
                    class="!w-full [&>button]:flex-1 [&>button]:justify-center"
                    @update:model-value="showPart"
                />
            </template>
            <template v-if="part === 'reads'">
                <p
                    v-if="memo.replacementWithdrawnOn"
                    :class="HR_NOTE"
                    data-test="memo-applies-again"
                >
                    Its replacement was withdrawn on
                    {{ memo.replacementWithdrawnOn }}; this memo applies again.
                </p>
                <p
                    v-if="memo.status === 'withdrawn'"
                    :class="HR_NOTE"
                    data-test="memo-withdrawn"
                >
                    Withdrawn {{ memo.withdrawnOn }} by {{ memo.withdrawnBy
                    }}<template v-if="memo.withdrawnReason">
                        ({{ memo.withdrawnReason }})</template
                    >. {{ memo.read }} of {{ memo.expected }} had read it; every
                    read is kept.
                </p>
                <template v-else>
                    <p
                        v-if="memo.status === 'replaced'"
                        :class="HR_NOTE"
                        data-test="memo-replaced-note"
                    >
                        Replaced by "{{ memo.replacedByTitle }}". The people
                        below are asked to read the newer memo.
                    </p>
                    <NotYetList
                        :people="memo.notYet"
                        label="Staff who have not read this memo"
                        empty="Everyone expected now has read it."
                        data-test="memo-not-yet"
                    />
                </template>
            </template>
            <template v-else>
                <p
                    v-if="bodies[memo.id] !== undefined"
                    :class="TEXT"
                    data-test="memo-body"
                >
                    {{ bodies[memo.id] }}
                </p>
                <div
                    v-else-if="opening !== memo.id"
                    class="flex flex-col items-start gap-2"
                >
                    <p
                        v-if="openError[memo.id]"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ openError[memo.id] }}
                    </p>
                    <Button
                        variant="outline"
                        :class="HR_ROW"
                        @click="openMemo(memo, false)"
                        >Try again</Button
                    >
                </div>
                <p
                    v-else
                    class="text-[13px] text-muted-foreground"
                    role="status"
                >
                    Opening…
                </p>
            </template>
            <template v-if="memo.status !== 'withdrawn'" #more>
                <button
                    v-if="memo.status === 'open' || memo.status === 'closed'"
                    type="button"
                    :class="HR_LINK.blue"
                    data-test="memo-replace"
                    @click="startPublish(memo.id)"
                >
                    Replace with a new memo
                </button>
                <button
                    type="button"
                    :class="HR_LINK.red"
                    @click="askWithdraw(memo)"
                >
                    Withdraw
                </button>
            </template>
            <template #foot>
                <Button variant="outline" @click="close(false)">Close</Button>
                <Button v-if="memo.hasPdf" as-child variant="outline">
                    <a :href="pdfUrl(memo.id)" target="_blank" rel="noopener"
                        >Open the PDF</a
                    >
                </Button>
            </template>
        </HrFormDialog>
    </template>

    <MemoForm v-if="memos.canPublish" :options="memos.options" :page="page" />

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
        <div v-if="withdrawing" class="grid gap-1.5">
            <Label id="withdraw-reason-label">Reason *</Label>
            <OperationalSelect
                :model-value="withdrawReason"
                :options="memos.options.withdrawReasons"
                label="Reason"
                labelledby="withdraw-reason-label"
                placeholder="Select a reason"
                trigger-class="max-lg:min-h-11"
                @update:model-value="(v) => (withdrawReason = String(v))"
            />
            <InputError :message="errors.reason" />
        </div>
    </OperationalConfirmDialog>
</template>
