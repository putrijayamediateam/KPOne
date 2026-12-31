<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SettingsFrame from '@/components/settings/SettingsFrame.vue';
import { Button } from '@/components/ui/button';
import { PageFrame } from '@/components/ui/page-frame';
import { OperationalTabs } from '@/components/ui/tabs';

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
const list = computed(() =>
    tab.value === 'phrases'
        ? props.phraseDrafts.map((d) => ({
              ...d,
              name: d.labelEn,
              second: d.labelMs,
              kind: d.kindLabel,
          }))
        : props.drafts.map((d) => ({
              ...d,
              second: d.icd10Code ?? '—',
              kind: '',
          })),
);
</script>

<template>
    <Head title="Review clinical suggestions" />
    <PageFrame width="default">
        <SettingsFrame current="suggestions" />
        <div class="flex min-w-0 flex-col gap-4">
            <OperationalTabs
                v-model="tab"
                :tabs="tabs"
                label="Clinical suggestions"
                variant="pill"
                class="w-fit max-w-full"
            />
            <p
                v-if="error"
                role="alert"
                class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
            >
                {{ error }}
            </p>
            <section
                class="min-w-0 rounded-2xl bg-card p-3 shadow-card sm:p-4 dark:ring-1 dark:ring-white/5"
                aria-label="Pending review"
            >
                <p
                    v-if="!list.length"
                    class="py-8 text-center text-[14px] text-muted-foreground"
                >
                    Nothing to review.
                </p>
                <table v-else class="w-full text-left text-[14px]">
                    <thead>
                        <tr
                            class="border-b text-[13px] text-muted-foreground [&_th]:px-2 [&_th]:py-2.5 [&_th]:font-medium"
                        >
                            <th>
                                {{ tab === 'phrases' ? 'Phrase' : 'Diagnosis' }}
                            </th>
                            <th class="max-md:hidden">
                                {{
                                    tab === 'phrases'
                                        ? 'Bahasa Melayu'
                                        : 'ICD-10 code'
                                }}
                            </th>
                            <th v-if="tab === 'phrases'" class="max-md:hidden">
                                Kind
                            </th>
                            <th class="max-lg:hidden">Entered by</th>
                            <th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="d in list"
                            :key="`${tab}-${d.id}`"
                            class="border-b last:border-b-0 [&_td]:px-2 [&_td]:py-3"
                        >
                            <td>
                                <span class="font-semibold">{{ d.name }}</span
                                ><span
                                    class="block text-[13px] text-muted-foreground md:hidden"
                                    >{{ d.second }}</span
                                >
                            </td>
                            <td class="max-md:hidden">{{ d.second }}</td>
                            <td v-if="tab === 'phrases'" class="max-md:hidden">
                                {{ d.kind }}
                            </td>
                            <td class="max-lg:hidden">
                                {{ d.enteredLabel.replace('Entered by ', '') }}
                            </td>
                            <td class="text-right">
                                <span
                                    v-if="d.ownEntry"
                                    class="text-[13px] text-muted-foreground"
                                    >Your entry</span
                                ><Button
                                    v-else
                                    variant="outline"
                                    size="sm"
                                    class="rounded-full"
                                    :disabled="busy !== null"
                                    :aria-label="`Approve ${d.name}`"
                                    @click="approve(d, tab)"
                                    >Approve</Button
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>
    </PageFrame>
</template>
