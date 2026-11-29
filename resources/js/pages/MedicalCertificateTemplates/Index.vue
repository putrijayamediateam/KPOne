<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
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
const approved = computed(
    () =>
        props.revisions.filter((revision) => revision.productionApproved)
            .length,
);
const selected = computed(() =>
    props.revisions.find((revision) => revision.language === language.value),
);
</script>

<template>
    <Head title="MC template previews" />
    <PageFrame width="wide">
        <PageHeader title="MC template previews" />
        <p
            class="rounded-[12px] bg-warning-wash p-3 text-sm text-warning"
            role="status"
        >
            Draft wording for review. Not production-approved. No patient data,
            numbering, issuance or printing is available here.
        </p>
        <section
            class="flex flex-wrap gap-2"
            aria-label="Summary"
            data-testid="mc-strip"
        >
            <span
                class="inline-flex items-baseline gap-2 rounded-full border bg-card px-4 py-2 text-sm"
                ><span class="text-lg font-semibold tabular-nums">{{
                    revisions.length
                }}</span
                >{{ revisions.length === 1 ? 'template' : 'templates' }}</span
            >
            <span
                class="inline-flex items-baseline gap-2 rounded-full border bg-card px-4 py-2 text-sm"
                ><span class="text-lg font-semibold tabular-nums">{{
                    approved
                }}</span
                >approved</span
            >
            <span
                class="inline-flex items-baseline gap-2 rounded-full border bg-card px-4 py-2 text-sm"
                ><span class="text-lg font-semibold tabular-nums">{{
                    revisions.length - approved
                }}</span
                >draft</span
            >
        </section>
        <div
            v-if="selected"
            class="grid min-w-0 gap-4 xl:grid-cols-[minmax(0,1fr)_340px] xl:items-start"
        >
            <section
                class="grid min-w-0 gap-4 rounded-xl border bg-card p-4 shadow-card md:p-5"
            >
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold">
                            Fixed template · Revision {{ selected.revision }}
                        </h2>
                        <p class="text-[12.5px] text-muted-foreground">
                            Sample data only · no patient
                        </p>
                    </div>
                    <div class="grid w-full gap-1 sm:w-56">
                        <label id="mc-language-label" for="mc-language"
                            >Language</label
                        >
                        <OperationalSelect
                            id="mc-language"
                            v-model="language"
                            label="Language"
                            labelledby="mc-language-label"
                            :options="languageOptions"
                        />
                    </div>
                </div>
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
            <aside
                class="grid min-w-0 gap-4 rounded-xl border bg-card p-4 shadow-card md:p-5"
                aria-label="Template details"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-semibold">
                        {{
                            selected.language === 'bm'
                                ? 'Bahasa Melayu'
                                : 'English'
                        }}
                        · Revision {{ selected.revision }}
                    </h2>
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
                <p class="text-sm text-muted-foreground">
                    System-controlled layout and plain-text wording. No editor,
                    uploads or price to patient.
                </p>
                <p class="text-sm [overflow-wrap:anywhere] whitespace-pre-wrap">
                    {{ selected.wording }}
                </p>
                <h3 class="font-medium">Allowlisted fields</h3>
                <ul class="flex flex-wrap gap-2">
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
                <p class="text-xs text-muted-foreground">
                    Renderer {{ selected.rendererVersion }}
                </p>
            </aside>
        </div>
    </PageFrame>
</template>
