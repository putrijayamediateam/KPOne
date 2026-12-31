<script setup lang="ts">
// Issue a letter, an appointment letter, or a replacement: the fields with the letter beside them as it fills, then the
// letter exactly as the server will store it (HR prototype, 28 Dec 2026). Nothing is sent.
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import { ErrorState } from '@/components/ui/state';
import type {
    LettersPageProps,
    useLettersPage,
} from '@/composables/hr/useLettersPage';
import { dots } from '@/lib/hr-ui';

const props = defineProps<{
    letters: LettersPageProps['letters'];
    page: ReturnType<typeof useLettersPage>;
}>();
const {
    issue,
    preview,
    loadPreview,
    sendIssue,
    chosenWorker,
    chosenTemplate,
    templateOptions,
    workerOptions,
    textareaClass,
} = props.page;

const PAY_UNITS = [
    { value: 'month', label: 'A month', en: 'a month', bm: 'sebulan' },
    { value: 'hour', label: 'An hour', en: 'an hour', bm: 'sejam' },
];
const PROBATION = [
    { value: '3', label: '3 months', en: '3 months', bm: '3 bulan' },
    { value: '6', label: '6 months', en: '6 months', bm: '6 bulan' },
    { value: 'none', label: 'None', en: 'None', bm: 'Tiada' },
];
const LANGUAGES = [
    { value: 'en', label: 'English' },
    { value: 'bm', label: 'Bahasa Melayu' },
];
const PHRASES = {
    en: [
        'Please reply in writing within 3 working days.',
        'Please sign and return a copy.',
    ],
    bm: [
        'Sila balas secara bertulis dalam masa 3 hari bekerja.',
        'Sila tandatangan dan pulangkan satu salinan.',
    ],
};
const language = computed(() => (issue.language === 'bm' ? 'bm' : 'en'));
const addPhrase = (phrase: string) => {
    issue.details = [issue.details.trimEnd(), phrase].filter(Boolean).join(' ');
};

// ---- The letter while the form is filled in; the server makes the final text when HR presses Continue ----
const day = (iso: string) =>
    iso &&
    new Intl.DateTimeFormat(language.value === 'bm' ? 'ms-MY' : 'en-GB', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${iso}T00:00:00Z`));
const pay = computed(() => {
    const amount = Number(issue.pay.replace(/,/g, ''));

    return issue.pay.trim() && Number.isFinite(amount)
        ? `RM ${amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${PAY_UNITS.find((u) => u.value === issue.pay_unit)?.[language.value]}`
        : '';
});
const source = computed(() =>
    issue.appointment ? props.letters.appointment : chosenTemplate.value,
);
const live = computed(() => {
    if (!source.value) {
        return '';
    }

    const w = chosenWorker.value;
    const values: Record<string, string | null | undefined> = {
        name: w?.name,
        position: issue.appointment ? issue.job_title.trim() : w?.position,
        branch: props.letters.branches.find(
            (b) =>
                b.value === (issue.appointment ? issue.branch_id : w?.branchId),
        )?.label,
        start_date: day(
            issue.appointment ? issue.start_date : (w?.startsOn ?? ''),
        ),
        date: day(props.letters.today),
        details: issue.details.trim(),
        salary: pay.value,
        probation: PROBATION.find((p) => p.value === issue.probation)?.[
            language.value
        ],
    };

    return source.value[language.value === 'bm' ? 'bodyBm' : 'bodyEn'].replace(
        /\{([a-z_]+)\}/g,
        (_, field: string) => values[field] || '……',
    );
});
const reviewing = computed(() => preview.text !== null);
const title = computed(() =>
    reviewing.value
        ? preview.title
        : (source.value?.[language.value === 'bm' ? 'titleBm' : 'title'] ?? ''),
);
const kind = computed(() =>
    issue.appointment ? 'Appointment letter' : 'Issue a letter',
);
const organisation = usePage().props.auth.user?.organisation?.name;

// A refusal that belongs to no field of this form is shown at the top.
const FIELDS = [
    'worker_id',
    'template_id',
    'details',
    'language',
    'job_title',
    'branch_id',
    'start_date',
    'pay',
    'pay_unit',
    'probation',
];
const other = computed(
    () =>
        Object.entries(preview.errors).find(([k]) => !FIELDS.includes(k))?.[1],
);
</script>

<template>
    <HrFormDialog
        v-model:open="issue.open"
        :title="
            reviewing
                ? issue.replaces
                    ? 'Issue the replacement?'
                    : 'Issue this letter?'
                : issue.replaces
                  ? `Replace ${issue.replacesReference}`
                  : kind
        "
        :hero="{
            label: dots(
                chosenWorker ? `For ${chosenWorker.name}` : 'Letter',
                issue.replaces && `replaces ${issue.replacesReference}`,
            ),
            value: title || 'Letter',
            detail: reviewing
                ? `It gets the next number and cannot be edited.${issue.replaces ? ` ${issue.replacesReference} becomes void as replaced.` : ''}`
                : undefined,
        }"
        :width="reviewing ? 'sm:max-w-[720px]' : 'sm:max-w-[1040px]'"
        data-test="letter-form"
    >
        <div
            class="grid items-start gap-5"
            :class="!reviewing && 'lg:grid-cols-[1fr_1fr]'"
        >
            <form
                v-if="!reviewing"
                id="letter-form"
                class="flex min-w-0 flex-col gap-4"
                @submit.prevent="loadPreview"
            >
                <ErrorState v-if="other" :message="other" />
                <div class="grid gap-1.5">
                    <Label id="issue-worker-label">Staff file *</Label>
                    <OperationalSelect
                        v-model="issue.worker"
                        :options="workerOptions"
                        label="Staff file"
                        labelledby="issue-worker-label"
                        placeholder="Choose a staff file"
                        :disabled="!!issue.replaces"
                        trigger-class="max-lg:min-h-11"
                        :invalid="Boolean(preview.errors.worker_id)"
                    />
                    <p class="text-xs text-muted-foreground">
                        Only a Director issues a letter to a Director or the HR
                        Manager.
                    </p>
                    <InputError :message="preview.errors.worker_id" />
                </div>

                <template v-if="issue.appointment">
                    <div class="grid gap-x-3 gap-y-4 sm:grid-cols-2">
                        <div class="grid content-start gap-1.5">
                            <Label for="issue-position">Position *</Label>
                            <Input
                                id="issue-position"
                                v-model="issue.job_title"
                                maxlength="80"
                                :aria-invalid="!!preview.errors.job_title"
                            />
                            <InputError :message="preview.errors.job_title" />
                        </div>
                        <div class="grid content-start gap-1.5">
                            <Label id="issue-branch-label">Branch *</Label>
                            <OperationalSelect
                                v-model="issue.branch_id"
                                :options="letters.branches"
                                label="Branch"
                                labelledby="issue-branch-label"
                                placeholder="Choose a branch"
                                trigger-class="max-lg:min-h-11"
                                :invalid="Boolean(preview.errors.branch_id)"
                            />
                            <InputError :message="preview.errors.branch_id" />
                        </div>
                        <div class="grid content-start gap-1.5">
                            <Label for="issue-start">Start date *</Label>
                            <DateField
                                id="issue-start"
                                v-model="issue.start_date"
                                :aria-invalid="!!preview.errors.start_date"
                            />
                            <InputError :message="preview.errors.start_date" />
                        </div>
                        <div class="grid content-start gap-1.5">
                            <Label for="issue-pay">Pay (RM) *</Label>
                            <Input
                                id="issue-pay"
                                v-model="issue.pay"
                                inputmode="decimal"
                                autocomplete="off"
                                :aria-invalid="!!preview.errors.pay"
                            />
                            <InputError :message="preview.errors.pay" />
                        </div>
                        <div class="grid content-start gap-1.5">
                            <span class="text-[13px] font-medium"
                                >Pay period</span
                            >
                            <PolicyTabs
                                v-model="issue.pay_unit"
                                :options="PAY_UNITS"
                                label="Pay period"
                                remember="letter-pay-unit"
                            />
                        </div>
                        <div class="grid content-start gap-1.5 sm:col-span-2">
                            <span class="text-[13px] font-medium"
                                >Probation</span
                            >
                            <PolicyTabs
                                v-model="issue.probation"
                                :options="PROBATION"
                                label="Probation"
                                remember="letter-probation"
                            />
                        </div>
                    </div>
                </template>

                <template v-else>
                    <div class="grid gap-1.5">
                        <span
                            id="issue-template-label"
                            class="text-[13px] font-medium"
                            >Template *</span
                        >
                        <!-- Pills while they fit; a list once the clinic has many templates. -->
                        <PolicyTabs
                            v-if="templateOptions.length <= 6"
                            v-model="issue.template"
                            :options="templateOptions"
                            label="Template"
                            remember="letter-template"
                            data-test="letter-template"
                        />
                        <OperationalSelect
                            v-else
                            v-model="issue.template"
                            :options="templateOptions"
                            label="Template"
                            labelledby="issue-template-label"
                            trigger-class="max-lg:min-h-11"
                        />
                        <InputError :message="preview.errors.template_id" />
                    </div>
                    <div v-if="chosenTemplate?.hasDetails" class="grid gap-1.5">
                        <Label for="issue-details"
                            >Paragraph for this letter *</Label
                        >
                        <textarea
                            id="issue-details"
                            v-model="issue.details"
                            rows="4"
                            maxlength="2000"
                            :class="textareaClass"
                            aria-describedby="issue-details-help"
                            :aria-invalid="
                                preview.errors.details ? 'true' : undefined
                            "
                        ></textarea>
                        <div class="mt-1 flex flex-wrap gap-2">
                            <Button
                                v-for="phrase in PHRASES[language]"
                                :key="phrase"
                                type="button"
                                variant="outline"
                                size="sm"
                                class="h-auto min-h-11 rounded-full py-1 text-left text-[12.5px] whitespace-normal sm:min-h-8"
                                @click="addPhrase(phrase)"
                                >{{ phrase }}</Button
                            >
                        </div>
                        <p
                            id="issue-details-help"
                            class="text-xs text-muted-foreground"
                        >
                            Plain text, {{ issue.details.length }} of 2,000
                            characters.
                        </p>
                        <InputError :message="preview.errors.details" />
                    </div>
                </template>

                <div class="grid gap-1.5">
                    <span class="text-[13px] font-medium">Language</span>
                    <PolicyTabs
                        v-model="issue.language"
                        :options="LANGUAGES"
                        label="Language"
                        remember="letter-language"
                    />
                    <InputError :message="preview.errors.language" />
                </div>
            </form>
            <figure
                class="min-w-0 rounded-[18px] bg-muted p-4 lg:sticky lg:top-0"
                data-test="letter-preview"
            >
                <!-- The paper stays white in dark mode, as a printed page. -->
                <article
                    class="min-h-[340px] rounded-[6px] bg-white px-6 py-7 text-[13.5px] leading-relaxed text-[#1d1d1f] shadow-card"
                    :lang="language === 'bm' ? 'ms' : 'en'"
                    aria-label="Letter preview"
                >
                    <div class="border-b-2 border-[#1d1d1f] pb-3">
                        <p class="text-[17px] font-bold">{{ organisation }}</p>
                        <p class="text-[12.5px] text-[#6e6e73]">
                            Address and phone come from Business details
                        </p>
                    </div>
                    <p class="pt-4 text-[15px] font-semibold break-words">
                        {{ title }}
                    </p>
                    <p
                        class="pt-3 break-words whitespace-pre-wrap"
                        data-test="letter-preview-text"
                    >
                        {{ preview.text ?? live }}
                    </p>
                </article>
                <figcaption class="pt-2.5 text-[12.5px] text-muted-foreground">
                    {{
                        dots(
                            !reviewing && 'Live preview',
                            preview.text?.includes('……') &&
                                'The number replaces "……" when you issue',
                            issue.appointment &&
                                letters.appointment?.sample &&
                                'Sample wording: the clinic checks it before real use',
                        )
                    }}
                </figcaption>
            </figure>
        </div>
        <template #foot>
            <template v-if="reviewing">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="issue.processing"
                    @click="preview.text = null"
                    >Back</Button
                >
                <Button
                    type="button"
                    :disabled="issue.processing"
                    data-test="letter-issue-save"
                    @click="sendIssue"
                    >{{
                        issue.processing
                            ? 'Issuing…'
                            : issue.replaces
                              ? 'Issue replacement'
                              : 'Issue letter'
                    }}</Button
                >
            </template>
            <template v-else>
                <Button
                    type="button"
                    variant="outline"
                    @click="issue.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="letter-form"
                    :disabled="
                        preview.busy ||
                        !issue.worker ||
                        (!issue.appointment && !issue.template)
                    "
                    data-test="letter-preview-open"
                    >{{ preview.busy ? 'Preparing…' : 'Continue' }}</Button
                >
            </template>
        </template>
    </HrFormDialog>
</template>
