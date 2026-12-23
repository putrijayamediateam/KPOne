<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SettingsFrame from '@/components/settings/SettingsFrame.vue';
import { Button } from '@/components/ui/button';
import { PageFrame } from '@/components/ui/page-frame';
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

// Settings rebuild (23 Dec 2026): one card like Consultation settings; Diagnoses and Phrases are pills inside it and the
// review rules sit under the title (no help panel).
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
const CARD =
    'min-w-0 rounded-[18px] bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5';
const PILL =
    'inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8';
const OWN =
    'inline-flex rounded-full bg-[#fff4dc] px-2.5 py-0.5 text-[12px] font-semibold text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300';
</script>

<template>
    <Head title="Review clinical suggestions" />
    <PageFrame width="default">
        <SettingsFrame current="suggestions" />
        <section :class="CARD" aria-labelledby="review-title">
            <h2 id="review-title" class="text-[15px] font-bold">
                Review clinical suggestions
            </h2>
            <p class="mt-0.5 text-[12px] text-muted-foreground">
                {{ waiting }} waiting for your approval · only approved items
                are offered to doctors while they type · you cannot approve an
                item you entered or changed
            </p>
            <div
                role="tablist"
                aria-label="Suggestion lists"
                class="relative mt-4 inline-flex max-w-full items-center gap-0.5 rounded-full bg-muted p-[3px]"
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
                            ? 'bg-card font-semibold text-foreground shadow-card'
                            : '',
                    ]"
                    @click="tab = t.value"
                >
                    {{ t.label
                    }}<span
                        class="rounded-full bg-primary px-1.5 text-[12px] leading-[18px] font-semibold text-primary-foreground tabular-nums"
                        >{{ t.count }}</span
                    >
                </button>
            </div>
            <p v-if="error" role="alert" class="mt-3 text-sm text-destructive">
                {{ error }}
            </p>
            <div
                v-show="tab === 'diagnoses'"
                id="review-diagnoses"
                role="tabpanel"
                aria-labelledby="review-diagnoses-title"
                class="mt-4"
            >
                <h3 id="review-diagnoses-title" class="sr-only">
                    Diagnoses · {{ draftTotal }} waiting
                </h3>
                <p
                    v-if="drafts.length === 0"
                    class="rounded-[12px] bg-black/[0.04] px-4 py-6 text-center text-sm text-muted-foreground dark:bg-white/[0.06]"
                >
                    No diagnoses are waiting. A diagnosis added in Consultation
                    settings appears here until a doctor approves it.
                </p>
                <table v-else class="w-full text-[14px]">
                    <thead
                        class="border-b text-left text-[12px] text-[#6e6e73] dark:text-zinc-400"
                    >
                        <tr>
                            <th scope="col" class="px-2.5 py-2 font-medium">
                                Diagnosis
                            </th>
                            <th
                                scope="col"
                                class="w-32 px-2.5 py-2 font-medium"
                            >
                                ICD-10 code
                            </th>
                            <th scope="col" class="px-2.5 py-2 font-medium">
                                Entered
                            </th>
                            <th scope="col" class="px-2.5 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="draft in drafts"
                            :key="draft.id"
                            class="border-b last:border-b-0"
                        >
                            <td class="px-2.5 py-3 font-semibold break-words">
                                {{ draft.name }}
                            </td>
                            <td class="px-2.5 py-3 tabular-nums">
                                {{ draft.icd10Code ?? '·' }}
                            </td>
                            <td
                                class="px-2.5 py-3 text-[12px] text-muted-foreground"
                            >
                                {{ draft.enteredLabel }}
                            </td>
                            <td class="px-2.5 py-3 text-right">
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
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-show="tab === 'phrases'"
                id="review-phrases"
                role="tabpanel"
                aria-labelledby="review-phrases-title"
                class="mt-4"
            >
                <h3 id="review-phrases-title" class="sr-only">
                    Phrases · {{ phraseDraftTotal }} waiting
                </h3>
                <p
                    v-if="phraseDrafts.length === 0"
                    class="rounded-[12px] bg-black/[0.04] px-4 py-6 text-center text-sm text-muted-foreground dark:bg-white/[0.06]"
                >
                    No phrases are waiting. A phrase added or changed in
                    Prescribing phrases appears here until a doctor approves it.
                </p>
                <table v-else class="w-full text-[14px]">
                    <thead
                        class="border-b text-left text-[12px] text-[#6e6e73] dark:text-zinc-400"
                    >
                        <tr>
                            <th scope="col" class="px-2.5 py-2 font-medium">
                                Phrase
                            </th>
                            <th scope="col" class="px-2.5 py-2 font-medium">
                                Bahasa Melayu
                            </th>
                            <th scope="col" class="px-2.5 py-2 font-medium">
                                Entered
                            </th>
                            <th scope="col" class="px-2.5 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="phrase in phraseDrafts"
                            :key="phrase.id"
                            class="border-b last:border-b-0"
                        >
                            <td class="px-2.5 py-3 break-words">
                                <span class="block font-semibold">{{
                                    phrase.labelEn
                                }}</span>
                                <span
                                    class="block text-[12px] text-muted-foreground"
                                    >{{ phrase.kindLabel }}</span
                                >
                            </td>
                            <td class="px-2.5 py-3 break-words">
                                {{ phrase.labelMs }}
                            </td>
                            <td
                                class="px-2.5 py-3 text-[12px] text-muted-foreground"
                            >
                                {{ phrase.enteredLabel }}
                            </td>
                            <td class="px-2.5 py-3 text-right">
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
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p class="mt-3 text-[12px] text-muted-foreground">
                    A phrase whose wording is changed comes back here for
                    approval.
                </p>
            </div>
        </section>
    </PageFrame>
</template>
