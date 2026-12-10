<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import ClinicSettingsTabs from '@/components/settings/ClinicSettingsTabs.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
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
}>();
const language = ref('en');
const languageOptions = [
    { value: 'en', label: 'English' },
    { value: 'bm', label: 'Bahasa Melayu' },
];
const selected = computed(() =>
    props.revisions.find((revision) => revision.language === language.value),
);

// Layout B (owner, 9 Dec 2026): one card per language with its revision and status on the left, its paper on the
// right. Only the screen changes; the wording, the paper layout, the revisions and the approval state come from the
// server unchanged.
const cards = computed(() =>
    languageOptions
        .map((option) => ({
            ...option,
            revision: props.revisions.find((r) => r.language === option.value),
        }))
        .filter((card) => card.revision !== undefined),
);
const CARD =
    'min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';
</script>

<template>
    <Head title="Medical Certificate Template Previews" />
    <PageFrame width="wide">
        <PageHeader title="Medical Certificate Template Previews">
            <template #back>
                <BackLink href="/clinic-management" label="Clinic Management" />
            </template>
            <template #description>
                The fixed certificate wording, shown with sample data. Choose a
                language to see its paper.
            </template>
        </PageHeader>
        <ClinicSettingsTabs current="mc" />
        <div
            v-if="selected"
            class="grid min-w-0 items-start gap-4 lg:grid-cols-[300px_minmax(0,1fr)]"
        >
            <div class="flex min-w-0 flex-col gap-4">
                <fieldset
                    class="flex flex-col gap-2"
                    aria-label="Template language"
                    data-testid="mc-strip"
                >
                    <legend class="sr-only">Template language</legend>
                    <label
                        v-for="card in cards"
                        :key="card.value"
                        class="flex min-h-11 cursor-pointer flex-col gap-1 rounded-2xl p-4 shadow-card transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring dark:ring-1 dark:ring-white/5"
                        :class="
                            language === card.value
                                ? 'row-chosen'
                                : 'bg-card hover:bg-muted'
                        "
                    >
                        <input
                            v-model="language"
                            type="radio"
                            name="mc-language"
                            :value="card.value"
                            class="sr-only"
                        />
                        <span class="flex items-center justify-between gap-2">
                            <span
                                class="text-[15px]"
                                :class="
                                    language === card.value
                                        ? 'font-semibold text-link'
                                        : 'font-medium'
                                "
                                >{{ card.label }}</span
                            >
                            <StatusBadge
                                status="mc_template"
                                :label="
                                    card.revision!.productionApproved
                                        ? 'Approved'
                                        : 'Draft'
                                "
                                :tone="
                                    card.revision!.productionApproved
                                        ? 'success'
                                        : 'warning'
                                "
                            />
                        </span>
                        <span class="text-[13px] text-muted-foreground"
                            >Revision {{ card.revision!.revision }} ·
                            {{
                                card.revision!.productionApproved
                                    ? 'production-approved'
                                    : 'not production-approved'
                            }}</span
                        >
                    </label>
                </fieldset>
                <section
                    :class="CARD"
                    aria-labelledby="mc-fields-title"
                    class="flex flex-col gap-2"
                >
                    <h2 id="mc-fields-title" class="text-sm font-semibold">
                        Allowlisted fields
                    </h2>
                    <ul class="flex flex-wrap gap-1.5">
                        <li
                            v-for="field in selected.mergeFields"
                            :key="field"
                            class="rounded-lg bg-muted px-2 py-1 font-mono text-xs"
                        >
                            {{ field }}
                        </li>
                    </ul>
                    <p class="text-sm">
                        Diagnosis is not a merge field. No diagnosis is inserted
                        automatically.
                    </p>
                    <p
                        class="border-t border-border/60 pt-2 text-sm text-muted-foreground"
                    >
                        System-controlled layout and plain-text wording. No
                        editor, uploads or price to patient.
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Renderer {{ selected.rendererVersion }}
                    </p>
                </section>
            </div>
            <section
                :class="CARD"
                class="grid gap-4"
                aria-labelledby="mc-paper-title"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 id="mc-paper-title" class="text-base font-semibold">
                            {{
                                selected.language === 'bm'
                                    ? 'Bahasa Melayu'
                                    : 'English'
                            }}
                            · Fixed template · Revision {{ selected.revision }}
                        </h2>
                        <p class="text-[12.5px] text-muted-foreground">
                            Sample data only · no patient
                        </p>
                    </div>
                    <StatusBadge
                        status="mc_template"
                        :label="
                            selected.productionApproved ? 'Approved' : 'Draft'
                        "
                        :tone="
                            selected.productionApproved ? 'success' : 'warning'
                        "
                    />
                </div>
                <p
                    v-if="!selected.productionApproved"
                    class="rounded-2xl bg-warning-wash px-4 py-3 text-sm text-warning"
                    role="status"
                >
                    Draft wording for review. Not production-approved. No
                    patient data, numbering, issuance or printing is available
                    here.
                </p>
                <p
                    v-else
                    class="rounded-2xl bg-success-wash px-4 py-3 text-sm text-success"
                    role="status"
                >
                    Approved wording. No patient data, numbering, issuance or
                    printing is available here.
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
            </section>
        </div>
    </PageFrame>
</template>
