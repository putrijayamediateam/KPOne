<script setup lang="ts">
// Issue an offer letter (owner, 28 Dec 2026, prototype idea 19): the terms, then the letter as it will print. The server
// fills the letter; nothing is sent to the candidate.
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import { csrf } from '@/components/hr/records/types';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import { ErrorState } from '@/components/ui/state';
import type { Application, Option } from '@/composables/hr/useApplicationsPage';
import { dots, HR_NOTE, hrDate } from '@/lib/hr-ui';

const props = defineProps<{
    application: Application;
    branches: Option[];
    branchId: string;
    today: string;
    filters?: Record<string, string>;
    errors: Record<string, string | undefined>;
}>();
const emit = defineEmits<{ saved: [] }>();
const open = defineModel<boolean>('open', { required: true });

const locum = props.application.type === 'locum';
const inDays = (days: number) => {
    const d = new Date(`${props.today}T00:00:00Z`);
    d.setUTCDate(d.getUTCDate() + days);

    return d.toISOString().slice(0, 10);
};
const form = reactive({
    job_title: props.application.position,
    branch_id:
        props.branchId ||
        (props.branches.length === 1 ? props.branches[0].value : ''),
    start_date: '',
    pay: '',
    pay_unit: locum ? 'hour' : 'month',
    probation: locum ? 'none' : '3',
    reply_by: inDays(7),
    language: 'en',
});
const PAY_UNITS = [
    { value: 'month', label: 'A month' },
    { value: 'hour', label: 'An hour' },
];
const PROBATION = [
    { value: '3', label: '3 months' },
    { value: '6', label: '6 months' },
    { value: 'none', label: 'None' },
];
const LANGUAGES = [
    { value: 'en', label: 'English' },
    { value: 'bm', label: 'Bahasa Melayu' },
];
const branch = computed(
    () => props.branches.find((b) => b.value === form.branch_id)?.label,
);

const letter = ref<null | {
    title: string;
    body: string;
    templateVersionId: number;
    sample: boolean;
}>(null);
const refused = ref<Record<string, string | undefined>>({});
const busy = ref(false);
const preview = async () => {
    busy.value = true;
    refused.value = {};

    try {
        const response = await fetch(
            `/hr/applications/${props.application.id}/offers/preview`,
            {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: JSON.stringify(form),
            },
        );
        const data = await response.json().catch(() => ({}));

        if (response.ok && typeof data.body === 'string') {
            letter.value = data;
        } else {
            refused.value = data.errors ?? {
                offer: 'The preview could not be made. Reload the page.',
            };
        }
    } catch {
        refused.value = {
            offer: 'The preview could not be made. Check the connection.',
        };
    } finally {
        busy.value = false;
    }
};
const back = () => {
    letter.value = null;
};

// One key for one press of Issue, so a repeat never makes a second letter.
let key = crypto.randomUUID();
const issue = () => {
    busy.value = true;
    router.post(
        `/hr/applications/${props.application.id}/offers`,
        {
            ...form,
            expected_template_version_id: letter.value?.templateVersionId,
            expected_offer: props.application.offer?.id ?? '',
            idempotency_key: key,
            ...props.filters,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => emit('saved'),
            onError: (failed) => {
                refused.value = failed;
                key = crypto.randomUUID();
                letter.value = null;
            },
            onFinish: () => (busy.value = false),
        },
    );
};
const other = computed(
    () => refused.value.offer ?? refused.value.records ?? refused.value.branch,
);
</script>

<template>
    <HrFormDialog
        v-model:open="open"
        :title="letter ? 'Issue this letter?' : 'Issue offer letter'"
        :hero="
            letter
                ? {
                      label: 'Letter',
                      value: letter.title,
                      detail: `For ${application.name}`,
                  }
                : {
                      label: 'Offer to',
                      value: application.name ?? '',
                      detail: dots(
                          form.job_title.trim(),
                          branch,
                          form.start_date &&
                              `starts ${hrDate(form.start_date)}`,
                      ),
                  }
        "
        data-test="offer-form"
    >
        <ErrorState v-if="other" :message="other" />
        <template v-if="letter">
            <p v-if="letter.sample" :class="HR_NOTE">
                Sample wording. Set the clinic's own in HR Policies, Letter
                templates.
            </p>
            <article
                class="rounded-[4px] border bg-white px-6 py-5 text-[13.5px] leading-[1.6] text-black shadow-sm"
                :lang="form.language === 'bm' ? 'ms' : 'en'"
                data-test="offer-preview"
            >
                <h3 class="mb-3 text-center text-[15px] font-bold">
                    {{ letter.title }}
                </h3>
                <p class="break-words whitespace-pre-line">{{ letter.body }}</p>
            </article>
        </template>
        <form
            v-else
            id="offer-form"
            class="grid items-start gap-x-3 gap-y-4 sm:grid-cols-2"
            @submit.prevent="preview"
        >
            <div class="grid gap-1.5">
                <Label for="offer-position">Position *</Label>
                <Input
                    id="offer-position"
                    v-model="form.job_title"
                    maxlength="80"
                    :aria-invalid="refused.job_title ? 'true' : undefined"
                />
                <InputError :message="refused.job_title" />
            </div>
            <div class="grid gap-1.5">
                <Label id="offer-branch-label">Branch *</Label>
                <OperationalSelect
                    v-model="form.branch_id"
                    :options="branches"
                    label="Branch"
                    labelledby="offer-branch-label"
                    placeholder="Choose a branch"
                    trigger-class="max-lg:min-h-11"
                    :invalid="Boolean(refused.branch_id)"
                />
                <InputError :message="refused.branch_id" />
            </div>
            <div class="grid gap-1.5">
                <Label for="offer-start">Start date *</Label>
                <DateField
                    id="offer-start"
                    v-model="form.start_date"
                    :min="today"
                    :aria-invalid="refused.start_date ? 'true' : undefined"
                />
                <InputError :message="refused.start_date" />
            </div>
            <div class="grid gap-1.5">
                <Label for="offer-reply">Reply by *</Label>
                <DateField
                    id="offer-reply"
                    v-model="form.reply_by"
                    :min="today"
                    :aria-invalid="refused.reply_by ? 'true' : undefined"
                />
                <InputError :message="refused.reply_by" />
            </div>
            <div class="grid gap-1.5">
                <Label for="offer-pay">Pay (RM) *</Label>
                <Input
                    id="offer-pay"
                    v-model="form.pay"
                    inputmode="decimal"
                    autocomplete="off"
                    :aria-invalid="refused.pay ? 'true' : undefined"
                />
                <InputError :message="refused.pay" />
            </div>
            <div class="grid gap-1.5">
                <span class="text-[13px] font-medium">Pay period</span>
                <PolicyTabs
                    v-model="form.pay_unit"
                    :options="PAY_UNITS"
                    label="Pay period"
                    remember="offer-pay-unit"
                />
            </div>
            <div class="grid gap-1.5">
                <span class="text-[13px] font-medium">Probation</span>
                <PolicyTabs
                    v-model="form.probation"
                    :options="PROBATION"
                    label="Probation"
                    remember="offer-probation"
                />
            </div>
            <div class="grid gap-1.5">
                <span class="text-[13px] font-medium">Language</span>
                <PolicyTabs
                    v-model="form.language"
                    :options="LANGUAGES"
                    label="Language"
                    remember="offer-language"
                />
            </div>
        </form>
        <template #foot>
            <template v-if="letter">
                <Button variant="outline" @click="back">Back</Button>
                <Button
                    :disabled="busy"
                    data-test="offer-confirm"
                    @click="issue"
                    >{{ busy ? 'Issuing…' : 'Issue letter' }}</Button
                >
            </template>
            <template v-else>
                <Button variant="outline" @click="open = false">Cancel</Button>
                <Button
                    type="submit"
                    form="offer-form"
                    :disabled="busy"
                    data-test="offer-preview-open"
                    >{{ busy ? 'Preparing…' : 'Preview' }}</Button
                >
            </template>
        </template>
    </HrFormDialog>
</template>
