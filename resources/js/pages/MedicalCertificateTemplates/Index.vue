<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import SettingsFrame from '@/components/settings/SettingsFrame.vue';
import { Button } from '@/components/ui/button';
import { PageFrame } from '@/components/ui/page-frame';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
const props = defineProps<{
    revisions: {
        language: string;
        revision: number;
        title: string;
        wording: string;
        mergeFields: string[];
        rendererVersion: string;
        productionApproved: boolean;
    }[];
    letters: {
        kind: 'referral' | 'attendance';
        name: string;
        revision: number;
        productionApproved: boolean;
        wording: Record<string, string>;
    }[];
}>();
const language = ref('en');
const languageOptions = [
    { value: 'en', label: 'English' },
    { value: 'bm', label: 'Bahasa Melayu' },
];
const selected = computed(() =>
    props.revisions.find((revision) => revision.language === language.value),
);

// Rebuild page 12 (owner, 23 Dec 2026): the prototype's two cards. "MC layout preview" with one button per language,
// and "MC templates" listing every document the doctor prints. The paper opens in a pop-up; nothing here saves,
// numbers, issues or prints. The wording, revisions and approval state come from the server unchanged.
const shown = ref<'' | 'mc' | 'referral' | 'attendance'>('');
const openMc = (value: string) => {
    language.value = value;
    shown.value = 'mc';
};
const letter = computed(() =>
    props.letters.find((row) => row.kind === shown.value),
);
const rows = computed(() => [
    ...languageOptions
        .map((option) => ({
            option,
            revision: props.revisions.find((r) => r.language === option.value),
        }))
        // Her pick 1B (23 Dec): only approved MC wording is listed; a draft language still opens from its Preview button.
        .filter((row) => row.revision?.productionApproved)
        .map((row) => ({
            key: `mc-${row.option.value}`,
            name: `Medical certificate (${row.option.label})`,
            revision: row.revision!.revision,
            approved: row.revision!.productionApproved,
            open: () => openMc(row.option.value),
        })),
    ...props.letters.map((row) => ({
        key: row.kind,
        name: row.name,
        revision: row.revision,
        approved: row.productionApproved,
        open: () => (shown.value = row.kind),
    })),
]);
const REFERRAL_FIELDS = [
    'recipient',
    'reason',
    'urgency',
    'history',
    'findings',
    'management',
    'diagnoses',
    'medicines',
    'allergies',
];
const attendanceStatement = computed(() =>
    (letter.value?.wording.statement ?? '')
        .replace(':patient', '[patient_name]')
        .replace(':clinic', '[branch_name]')
        .replace(':date', '[visit_date]'),
);
</script>

<template>
    <Head title="Medical Certificate Template Previews" />
    <PageFrame width="default">
        <SettingsFrame current="mc" />
        <section
            class="min-w-0 rounded-2xl bg-card p-3 shadow-card sm:p-4 dark:ring-1 dark:ring-white/5"
            aria-label="Documents"
        >
            <table class="w-full text-left text-[14px]">
                <thead>
                    <tr
                        class="border-b text-[13px] text-muted-foreground [&_th]:px-2 [&_th]:py-2.5 [&_th]:font-medium"
                    >
                        <th>Document</th>
                        <th class="max-sm:hidden">Revision</th>
                        <th>Status</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in rows"
                        :key="row.key"
                        class="border-b last:border-b-0 [&_td]:px-2 [&_td]:py-3"
                        :data-testid="`mc-row-${row.key}`"
                    >
                        <td class="font-semibold">
                            {{
                                row.key === 'mc-en'
                                    ? 'Medical certificate'
                                    : row.name
                            }}
                        </td>
                        <td class="tabular-nums max-sm:hidden">
                            {{ row.revision }}
                        </td>
                        <td>
                            <StatusBadge
                                :status="row.approved ? 'approved' : 'draft'"
                                :label="row.approved ? 'Approved' : 'Draft'"
                                :tone="row.approved ? 'success' : 'warning'"
                            />
                        </td>
                        <td class="text-right">
                            <Button
                                variant="outline"
                                size="sm"
                                class="rounded-full"
                                @click="row.open()"
                                >View<span class="sr-only">
                                    {{ row.name }}</span
                                ></Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
        <HrFormDialog
            :open="shown !== ''"
            title="Document preview"
            :hero="{
                label: 'Document',
                value:
                    shown === 'mc'
                        ? 'Medical certificate'
                        : (letter?.name ?? ''),
                detail: `Revision ${shown === 'mc' ? selected?.revision : letter?.revision} · ${(shown === 'mc' ? selected?.productionApproved : letter?.productionApproved) ? 'Approved' : 'Draft'}`,
            }"
            width="sm:max-w-[640px]"
            data-testid="mc-preview-dialog"
            @update:open="(o: boolean) => !o && (shown = '')"
        >
            <OperationalTabs
                v-if="shown === 'mc'"
                v-model="language"
                :tabs="
                    languageOptions.filter((o) =>
                        revisions.some((r) => r.language === o.value),
                    )
                "
                label="Language"
                variant="pill"
                class="w-fit max-w-full"
            />
            <template v-if="shown === 'mc' && selected">
                <section
                    aria-label="MC layout preview"
                    class="mx-auto w-full max-w-[520px] min-w-0 space-y-6 rounded-[14px] border bg-white p-5 text-black shadow-card sm:p-8"
                >
                    <p class="border-b pb-4 text-sm">
                        Issuing branch letterhead and optional logo<br />Preserved
                        when a certificate is issued
                    </p>
                    <h2 class="text-center text-lg font-semibold">
                        {{ selected.title }}
                    </h2>
                    <p class="text-right text-sm">
                        Date / Tarikh: [issue_date]
                    </p>
                    <p class="text-sm leading-7 [overflow-wrap:anywhere]">
                        {{ selected.wording }}
                    </p>
                    <div class="space-y-2 pt-6 text-sm">
                        <p>MC: [mc_number]</p>
                        <p>[doctor_name] · MMC: [mmc_number]</p>
                        <p class="pt-6">
                            Signature / Tandatangan: ____________________
                        </p>
                    </div>
                    <p class="border-t pt-4 text-xs">
                        Template layout preview only. Not an issued Medical
                        Certificate.
                    </p>
                </section>
                <details
                    class="rounded-[12px] bg-muted px-4 py-3"
                    data-testid="mc-fields"
                >
                    <summary class="cursor-pointer text-[13px] font-semibold">
                        Fields you can use ({{ selected.mergeFields.length }})
                    </summary>
                    <section
                        aria-labelledby="mc-fields-title"
                        class="mt-2 flex flex-col gap-2"
                    >
                        <h3 id="mc-fields-title" class="sr-only">
                            Allowlisted fields
                        </h3>
                        <ul class="flex flex-wrap gap-1.5">
                            <li
                                v-for="field in selected.mergeFields"
                                :key="field"
                                class="rounded-lg bg-card px-2 py-1 font-mono text-xs"
                            >
                                {{ field }}
                            </li>
                        </ul>
                    </section>
                </details>
            </template>

            <section
                v-else-if="letter"
                :aria-label="`${letter.name} preview`"
                class="mx-auto w-full max-w-[520px] min-w-0 space-y-4 rounded-[14px] border bg-white p-5 text-sm text-black shadow-card sm:p-8"
            >
                <p class="border-b pb-4">
                    Issuing branch letterhead and optional logo
                </p>
                <h2 class="text-center text-lg font-semibold">
                    {{ letter.wording.title }}
                </h2>
                <p class="text-right">Date / Tarikh: [issue_date]</p>
                <template v-if="letter.kind === 'referral'">
                    <p
                        v-for="field in REFERRAL_FIELDS"
                        :key="field"
                        class="[overflow-wrap:anywhere]"
                    >
                        {{ letter.wording[field] }}: ____________________
                    </p>
                </template>
                <template v-else>
                    <p>{{ letter.wording.recipient }}: ____________________</p>
                    <p class="leading-7 [overflow-wrap:anywhere]">
                        {{ attendanceStatement }}
                    </p>
                    <p class="[overflow-wrap:anywhere]">
                        {{ letter.wording.limitation }}
                    </p>
                </template>
                <p class="[overflow-wrap:anywhere]">
                    {{ letter.wording.consent }}
                </p>
                <p>[doctor_name] · MMC: [mmc_number]</p>
                <p class="border-t pt-4 text-xs">
                    Template layout preview only. Not an issued document.
                </p>
            </section>
            <template #foot
                ><Button variant="outline" @click="shown = ''"
                    >Close</Button
                ></template
            >
        </HrFormDialog>
    </PageFrame>
</template>
