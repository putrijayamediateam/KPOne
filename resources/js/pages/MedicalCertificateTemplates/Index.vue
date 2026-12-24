<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SettingsFrame from '@/components/settings/SettingsFrame.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageFrame } from '@/components/ui/page-frame';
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
const CARD =
    'min-w-0 rounded-[18px] bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5';
const CHIP = 'inline-flex rounded-full px-2.5 py-0.5 text-[12px] font-semibold';
const APPROVED =
    'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/15 dark:text-emerald-300';
const DRAFT =
    'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300';
const PRIMARY =
    'inline-flex h-9 items-center rounded-full bg-[#006ae0] px-3.5 text-[13px] font-semibold text-white hover:bg-[#005bc0]';
const closeClass =
    'grid size-[34px] shrink-0 place-items-center rounded-full bg-black/[0.06] text-[18px] dark:bg-white/10';
</script>

<template>
    <Head title="Medical Certificate Template Previews" />
    <PageFrame width="default">
        <SettingsFrame current="mc" />
        <div class="grid min-w-0 items-start gap-4 lg:grid-cols-2">
            <section
                :class="CARD"
                class="flex flex-wrap items-center justify-between gap-3"
                aria-labelledby="mc-preview-title"
                data-testid="mc-strip"
            >
                <div class="min-w-0">
                    <h2 id="mc-preview-title" class="text-[15px] font-bold">
                        MC layout preview
                    </h2>
                    <p class="text-[12px] text-muted-foreground">
                        Sample data only · no patient
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="option in languageOptions.filter((o) =>
                            revisions.some((r) => r.language === o.value),
                        )"
                        :key="option.value"
                        type="button"
                        :class="PRIMARY"
                        @click="openMc(option.value)"
                    >
                        Preview in {{ option.label }}
                    </button>
                </div>
            </section>
            <section :class="CARD" aria-labelledby="mc-list-title">
                <h2 id="mc-list-title" class="text-[15px] font-bold">
                    MC templates
                </h2>
                <p class="text-[12px] text-muted-foreground">
                    Documents the doctor prints
                </p>
                <table class="mt-3 w-full text-left text-[14px]">
                    <thead>
                        <tr class="text-[12px] text-muted-foreground">
                            <th class="px-2.5 py-2 font-medium">Template</th>
                            <th class="px-2.5 py-2 font-medium">Revision</th>
                            <th class="px-2.5 py-2 font-medium">Status</th>
                            <th class="px-2.5 py-2">
                                <span class="sr-only">Preview</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in rows"
                            :key="row.key"
                            class="border-t border-border/60"
                            :data-testid="`mc-row-${row.key}`"
                        >
                            <td class="px-2.5 py-2.5 font-semibold">
                                {{ row.name }}
                            </td>
                            <td class="px-2.5 py-2.5 whitespace-nowrap">
                                Revision {{ row.revision }}
                            </td>
                            <td class="px-2.5 py-2.5">
                                <span
                                    :class="[
                                        CHIP,
                                        row.approved ? APPROVED : DRAFT,
                                    ]"
                                    >{{
                                        row.approved ? 'Approved' : 'Draft'
                                    }}</span
                                >
                            </td>
                            <td class="px-2.5 py-2.5 text-right">
                                <button
                                    type="button"
                                    class="font-semibold text-link hover:underline"
                                    @click="row.open()"
                                >
                                    Preview
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>

        <Dialog
            :open="shown !== ''"
            @update:open="(open) => !open && (shown = '')"
        >
            <DialogContent
                class="max-h-[92dvh] overflow-y-auto p-5 sm:max-w-[720px]"
                :show-close-button="false"
                data-testid="mc-preview-dialog"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <DialogTitle as="h2" class="text-[19px] font-bold">
                            <template v-if="shown === 'mc' && selected"
                                >{{
                                    selected.language === 'bm'
                                        ? 'Bahasa Melayu'
                                        : 'English'
                                }}
                                · Fixed template · Revision
                                {{ selected.revision }}</template
                            >
                            <template v-else-if="letter"
                                >{{ letter.name }} · Revision
                                {{ letter.revision }}</template
                            >
                        </DialogTitle>
                        <DialogDescription
                            class="text-[12px] text-muted-foreground"
                            >Sample data only · no patient</DialogDescription
                        >
                    </div>
                    <button
                        type="button"
                        :class="closeClass"
                        aria-label="Close"
                        @click="shown = ''"
                    >
                        ×
                    </button>
                </div>

                <template v-if="shown === 'mc' && selected">
                    <p
                        v-if="!selected.productionApproved"
                        class="rounded-[12px] bg-[#fff4dc] px-4 py-3 text-[14px] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300"
                        role="status"
                    >
                        Draft wording for review. Not production-approved. No
                        patient data, numbering, issuance or printing is
                        available here.
                    </p>
                    <p
                        v-else
                        class="rounded-[12px] bg-[#e9f8ee] px-4 py-3 text-[14px] text-[#1d7a3a] dark:bg-emerald-500/15 dark:text-emerald-300"
                        role="status"
                    >
                        Approved wording. No patient data, numbering, issuance
                        or printing is available here.
                    </p>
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
                        <summary
                            class="cursor-pointer text-[13px] font-semibold"
                        >
                            Fields you can use ({{
                                selected.mergeFields.length
                            }})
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
                            <p class="text-[13px]">
                                Diagnosis is not a merge field. No diagnosis is
                                inserted automatically.
                            </p>
                            <p class="text-[12px] text-muted-foreground">
                                System-controlled layout and plain-text wording.
                                No editor, uploads or price to patient. Renderer
                                {{ selected.rendererVersion }}
                            </p>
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
                        <p>
                            {{ letter.wording.recipient }}: ____________________
                        </p>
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
            </DialogContent>
        </Dialog>
    </PageFrame>
</template>
