<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import ClinicSettingsTabs from '@/components/settings/ClinicSettingsTabs.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

type Draft = {
    id: number;
    name: string;
    icd10Code: string | null;
    lockVersion: number;
    ownEntry: boolean;
    enteredLabel: string;
};
type PhraseDraft = {
    id: number;
    kindLabel: string;
    labelEn: string;
    labelMs: string;
    lockVersion: number;
    ownEntry: boolean;
    enteredLabel: string;
};
const props = defineProps<{
    branchId: number;
    drafts: Draft[];
    phraseDrafts: PhraseDraft[];
    draftTotal: number;
    phraseDraftTotal: number;
}>();
const page = usePage();
const busy = ref<string | null>(null);
const keys = new Map<string, string>();
const waiting = computed(() => props.draftTotal + props.phraseDraftTotal);
const error = computed(
    () =>
        page.props.errors?.preset ||
        page.props.errors?.phrase ||
        page.props.errors?.expected_branch_id ||
        page.props.errors?.idempotency_key,
);
const approve = (
    draft: { id: number; lockVersion: number; ownEntry: boolean },
    path: string,
) => {
    if (busy.value !== null || draft.ownEntry) {
        return;
    }

    busy.value = `${path}:${draft.id}`;
    const token = `${path}:${draft.id}:${draft.lockVersion}`;
    const key = keys.get(token) ?? crypto.randomUUID();
    keys.set(token, key);
    router.patch(
        `/consultation-settings/review/${path}/${draft.id}`,
        {
            expected_branch_id: props.branchId,
            lock_version: draft.lockVersion,
            decision: 'approve',
            idempotency_key: key,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = null;
            },
        },
    );
};

// Layout B (owner, 9 Dec 2026): Diagnoses and Phrases are two sliding pills beside the title, one list at a time,
// with the review rules in a side panel that can be hidden.
type Tab = 'diagnoses' | 'phrases';
const tab = ref<Tab>(
    props.draftTotal === 0 && props.phraseDraftTotal > 0
        ? 'phrases'
        : 'diagnoses',
);
const tabs = computed(() => [
    {
        value: 'diagnoses' as const,
        label: 'Diagnoses',
        count: props.draftTotal,
    },
    {
        value: 'phrases' as const,
        label: 'Phrases',
        count: props.phraseDraftTotal,
    },
]);
const showHelp = ref(true);
const CARD =
    'min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';
const PILL =
    'inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8';
const OWN =
    'inline-flex rounded-full bg-warning-wash px-3 py-1 text-[12.5px] text-warning';
</script>

<template>
    <Head title="Review clinical suggestions" />
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
    >
        <PageHeader title="Review clinical suggestions">
            <template #back>
                <BackLink href="/clinic-management" label="Clinic Management" />
            </template>
            <template #title-extra>
                <div
                    role="tablist"
                    aria-label="Suggestion lists"
                    class="relative inline-flex max-w-full items-center gap-0.5 rounded-full bg-muted p-1"
                >
                    <SlidingPill remember="suggestion-review-tabs" />
                    <button
                        v-for="t in tabs"
                        :key="t.value"
                        type="button"
                        role="tab"
                        :aria-selected="tab === t.value"
                        :aria-controls="`review-${t.value}`"
                        :class="[
                            PILL,
                            tab === t.value
                                ? 'font-semibold text-foreground'
                                : '',
                        ]"
                        @click="tab = t.value"
                    >
                        {{ t.label
                        }}<span
                            class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                            >{{ t.count }}</span
                        >
                    </button>
                </div>
            </template>
            <template #description>
                {{ waiting }} waiting for your approval. Only approved items are
                offered to doctors while they type.
            </template>
            <template #actions>
                <button
                    v-if="!showHelp"
                    type="button"
                    class="inline-flex min-h-11 items-center rounded-full bg-muted px-4 text-sm font-medium hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    @click="showHelp = true"
                >
                    Show how review works
                </button>
            </template>
        </PageHeader>
        <ClinicSettingsTabs current="suggestions" />
        <p v-if="error" role="alert" class="text-sm text-destructive">
            {{ error }}
        </p>
        <div
            class="grid min-w-0 items-start gap-4"
            :class="showHelp && 'lg:grid-cols-[minmax(0,1fr)_300px]'"
        >
            <section
                v-show="tab === 'diagnoses'"
                id="review-diagnoses"
                role="tabpanel"
                aria-labelledby="review-diagnoses-title"
                :class="CARD"
            >
                <h2 id="review-diagnoses-title" class="text-sm font-semibold">
                    Diagnoses
                    <span class="font-normal text-muted-foreground"
                        >· {{ draftTotal }} waiting</span
                    >
                </h2>
                <p
                    v-if="drafts.length === 0"
                    class="mt-3 rounded-2xl bg-muted px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    No diagnoses are waiting. A diagnosis added in Consultation
                    settings appears here until a doctor approves it.
                </p>
                <ul v-else class="mt-2 divide-y divide-border/60">
                    <li
                        v-for="draft in drafts"
                        :key="draft.id"
                        class="flex flex-wrap items-center justify-between gap-3 py-3"
                    >
                        <div class="min-w-0">
                            <p class="text-sm font-medium break-words">
                                {{ draft.name
                                }}<span
                                    v-if="draft.icd10Code"
                                    class="font-normal text-muted-foreground"
                                >
                                    · ICD-10 {{ draft.icd10Code }}</span
                                >
                            </p>
                            <p class="text-[13px] text-muted-foreground">
                                {{ draft.enteredLabel }}
                            </p>
                        </div>
                        <span v-if="draft.ownEntry" :class="OWN"
                            >You entered this, so someone else approves
                            it.</span
                        >
                        <Button
                            v-else
                            variant="outline"
                            size="sm"
                            class="min-h-9 rounded-full px-4 max-lg:min-h-11"
                            :aria-label="`Approve ${draft.name}`"
                            :disabled="busy !== null"
                            @click="approve(draft, 'diagnoses')"
                            >Approve</Button
                        >
                    </li>
                </ul>
            </section>
            <section
                v-show="tab === 'phrases'"
                id="review-phrases"
                role="tabpanel"
                aria-labelledby="review-phrases-title"
                :class="CARD"
            >
                <h2 id="review-phrases-title" class="text-sm font-semibold">
                    Phrases
                    <span class="font-normal text-muted-foreground"
                        >· {{ phraseDraftTotal }} waiting</span
                    >
                </h2>
                <p
                    v-if="phraseDrafts.length === 0"
                    class="mt-3 rounded-2xl bg-muted px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    No phrases are waiting. A phrase added or changed in
                    Prescribing phrases appears here until a doctor approves it.
                </p>
                <ul v-else class="mt-2 divide-y divide-border/60">
                    <li
                        v-for="phrase in phraseDrafts"
                        :key="phrase.id"
                        class="flex flex-wrap items-center justify-between gap-3 py-3"
                    >
                        <div class="min-w-0">
                            <p class="text-[13px] text-muted-foreground">
                                {{ phrase.kindLabel }}
                            </p>
                            <p class="text-sm font-medium break-words">
                                {{ phrase.labelEn }}
                            </p>
                            <p class="text-sm break-words">
                                {{ phrase.labelMs }}
                            </p>
                            <p class="text-[13px] text-muted-foreground">
                                {{ phrase.enteredLabel }}
                            </p>
                        </div>
                        <span v-if="phrase.ownEntry" :class="OWN"
                            >You entered this, so someone else approves
                            it.</span
                        >
                        <Button
                            v-else
                            variant="outline"
                            size="sm"
                            class="min-h-9 rounded-full px-4 max-lg:min-h-11"
                            :aria-label="`Approve ${phrase.labelEn}`"
                            :disabled="busy !== null"
                            @click="approve(phrase, 'phrases')"
                            >Approve</Button
                        >
                    </li>
                </ul>
            </section>
            <section
                v-if="showHelp"
                aria-labelledby="review-help-title"
                :class="CARD"
                data-test="review-help"
            >
                <div class="flex items-center justify-between gap-2">
                    <h2 id="review-help-title" class="text-sm font-semibold">
                        How review works
                    </h2>
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center rounded-full px-3 text-[13px] font-medium text-muted-foreground hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        @click="showHelp = false"
                    >
                        Hide
                    </button>
                </div>
                <ul class="mt-2 divide-y divide-border/60 text-sm [&>li]:py-2">
                    <li>
                        Doctors are offered only approved diagnoses and phrases
                        while they type.
                    </li>
                    <li class="text-muted-foreground">
                        You cannot approve an item that you entered or changed.
                    </li>
                    <li class="text-muted-foreground">
                        A phrase whose wording is changed comes back here for
                        approval.
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
