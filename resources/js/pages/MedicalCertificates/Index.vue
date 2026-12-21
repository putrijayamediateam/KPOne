<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { createReusableTemplate } from '@vueuse/core';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { openRow } from '@/composables/useRowLink';
import { formatDate, formatDateTime } from '@/lib/presentation';

type Document = {
    id: number;
    number: string;
    issuedAt: string;
    status: string;
    canCorrect: boolean;
};
const props = defineProps<{
    certificates: {
        visitNumber: string;
        patientName: string;
        canFirstIssue: boolean;
        branchId: number;
        branchTimezone: string;
        lockVersion: number;
        canIssue: boolean;
        credentialVerified: boolean;
        canPrint: boolean;
        today: string;
        documents: Document[];
        page: number;
        hasMore: boolean;
    };
    // Page review 20 (owner, 8 Dec 2026, build A): shown inside the consultation's Documents tab.
    embedded?: boolean;
}>();
const page = usePage();
// Inside the consultation this page reloads only its own history and the consultation, so the doctor's note draft stays.
const reload = () =>
    props.embedded
        ? router.reload({ only: ['clinical', 'certificates'] })
        : router.reload();
const open = ref(false);
const saved = ref(false);
const loaded = ref(true);
const branchChanged = computed(
    () => props.certificates.branchId !== page.props.branchContext?.active?.id,
);
const baseUrl = computed(
    () =>
        `/visits/${encodeURIComponent(props.certificates.visitNumber)}/medical-certificates`,
);
const form = useForm({
    expected_branch_id: props.certificates.branchId,
    lock_version: props.certificates.lockVersion,
    idempotency_key: crypto.randomUUID(),
    action: 'issue',
    document_id: null as number | null,
    language: 'en',
    start_date: props.certificates.today,
    end_date: props.certificates.today,
    reason: '',
    reason_consent: false,
    change_reason: 'dates_corrected',
});
const clear = () => {
    form.cancel();
    form.reset();
    form.clearErrors();
};
const edit = (action: string, document: Document | null = null) => {
    clear();
    saved.value = false;
    form.action = action;
    form.document_id = document?.id ?? null;
    // A void is permanent, so it starts with no category picked and Confirm void stays off until one is (DD-87).
    form.change_reason = action === 'void' ? '' : 'dates_corrected';
    form.expected_branch_id = props.certificates.branchId;
    form.lock_version = props.certificates.lockVersion;
    form.idempotency_key = crypto.randomUUID();
    open.value = true;
};
watch(
    () => [
        form.action,
        form.document_id,
        form.language,
        form.start_date,
        form.end_date,
        form.reason,
        form.reason_consent,
        form.change_reason,
    ],
    () => {
        if (!form.processing) {
            form.idempotency_key = crypto.randomUUID();
        }
    },
);
watch(open, (value) => {
    if (!value) {
        clear();
    }
});
watch(
    [
        () => props.certificates.branchId,
        () => page.props.branchContext?.active?.id,
    ],
    () => {
        open.value = false;
        loaded.value = false;
        saved.value = false;
        clear();
    },
);
onBeforeUnmount(clear);
const submit = () => {
    if (form.processing || branchChanged.value) {
        return;
    }

    // The first MC is issued from the page itself (layout C), so it takes the branch and version shown on the page.
    if (!open.value) {
        form.expected_branch_id = props.certificates.branchId;
        form.lock_version = props.certificates.lockVersion;
    }

    form.post(baseUrl.value, {
        preserveScroll: true,
        // Inside the consultation the MC saves and returns there, keeping the doctor's unsaved note (build A).
        ...(props.embedded
            ? {
                  preserveState: true,
                  headers: { 'X-Return-To': 'consultation' },
              }
            : {}),
        onSuccess: () => {
            open.value = false;
            saved.value = true;
        },
    });
};
const days = computed(() => {
    const value =
        (Date.parse(form.end_date) - Date.parse(form.start_date)) / 86400000 +
        1;

    return Number.isInteger(value) && value > 0 ? value : 0;
});
// Page review 23 (owner, 8 Dec 2026, layout C): before the first MC the page is the issue form with a large live A4
// preview; after that the MCs show as a chain on a timeline, and Replace and Void open the same form in a dialog.
const [DefineMcForm, ReuseMcForm] = createReusableTemplate();
const inlineIssue = computed(
    () =>
        props.certificates.canIssue &&
        props.certificates.canFirstIssue &&
        props.certificates.credentialVerified &&
        props.certificates.documents.length === 0 &&
        props.certificates.page === 1 &&
        loaded.value &&
        !branchChanged.value,
);
const changeReasons = [
    { value: 'dates_corrected', label: 'Dates corrected' },
    { value: 'details_corrected', label: 'Details corrected' },
    { value: 'entered_in_error', label: 'Entered in error' },
    { value: 'patient_request', label: 'Patient request' },
];
const statusLabel: Record<string, string> = {
    current: 'Current',
    replaced: 'Replaced',
    void: 'Void',
};
const statusClass = (status: string) =>
    ({
        current: 'bg-success-wash text-success',
        replaced: 'bg-muted text-muted-foreground',
        void: 'bg-destructive/10 text-destructive',
    })[status] ?? 'bg-muted text-muted-foreground';
const dotClass = (status: string) =>
    ({
        current: 'bg-success',
        replaced: 'bg-muted-foreground/50',
        void: 'bg-destructive',
    })[status] ?? 'bg-muted-foreground/50';
const softCard =
    'rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';
const fieldClass =
    'mt-1 w-full rounded-2xl border border-input bg-field-fill px-3.5 py-2.5 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
</script>

<template>
    <Head v-if="!embedded" title="Medical certificates" />
    <DefineMcForm>
        <div
            class="grid items-start gap-5"
            :class="
                form.action === 'void'
                    ? ''
                    : 'md:grid-cols-[minmax(0,1fr)_minmax(260px,340px)]'
            "
        >
            <form class="space-y-4" @submit.prevent="submit">
                <template v-if="form.action !== 'void'">
                    <div class="text-sm">
                        <span class="text-muted-foreground">Language</span>
                        <p class="mt-1 font-medium">English · revision 3</p>
                        <InputError :message="form.errors.language" />
                    </div>
                    <div class="grid items-start gap-3 sm:grid-cols-2">
                        <label class="block text-sm"
                            ><span>Start date</span
                            ><DateField
                                v-model="form.start_date"
                                required
                                :max="certificates.today" /><InputError
                                :message="form.errors.start_date"
                        /></label>
                        <label class="block text-sm"
                            ><span>End date</span
                            ><DateField
                                v-model="form.end_date"
                                required
                                :min="form.start_date" /><InputError
                                :message="form.errors.end_date"
                        /></label>
                    </div>
                    <p class="text-sm">
                        <strong class="tabular-nums">{{ days }}</strong>
                        inclusive day(s) · maximum 30. Examination and issue
                        dates are recorded by the server.
                    </p>
                    <label class="block text-sm"
                        ><span>Reason to print (optional, 200 characters)</span
                        ><textarea
                            v-model="form.reason"
                            maxlength="200"
                            rows="2"
                            :class="fieldClass" /><InputError
                            :message="form.errors.reason"
                    /></label>
                    <p class="text-xs text-muted-foreground">
                        No diagnosis is copied automatically. Leave blank unless
                        the patient explicitly consents.
                    </p>
                    <label
                        v-if="form.reason"
                        class="flex items-start gap-2 text-sm"
                        data-testid="mc-reason-consent"
                        ><Checkbox
                            class="mt-0.5"
                            :model-value="form.reason_consent"
                            @update:model-value="
                                form.reason_consent = $event === true
                            "
                        />The patient explicitly consents to this reason
                        appearing on the MC.</label
                    ><InputError :message="form.errors.reason_consent" />
                </template>
                <div v-if="form.action !== 'issue'" class="text-sm">
                    <span id="mc-change-reason-label">{{
                        form.action === 'void' ? 'Reason' : 'Change category'
                    }}</span>
                    <div
                        role="radiogroup"
                        aria-labelledby="mc-change-reason-label"
                        class="mt-1.5 flex flex-wrap gap-2"
                        data-testid="mc-change-reason"
                    >
                        <label
                            v-for="option in changeReasons"
                            :key="option.value"
                            class="inline-flex min-h-11 cursor-pointer items-center rounded-full bg-muted px-3.5 text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground has-[:checked]:bg-primary/10 has-[:checked]:font-semibold has-[:checked]:text-foreground has-[:checked]:ring-[1.5px] has-[:checked]:ring-primary/35 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring lg:min-h-8"
                        >
                            <input
                                v-model="form.change_reason"
                                type="radio"
                                name="change_reason"
                                class="sr-only"
                                :value="option.value"
                            />{{ option.label }}
                        </label>
                    </div>
                    <InputError :message="form.errors.change_reason" />
                </div>
                <p v-if="form.action === 'void'" class="text-sm">
                    This permanently voids the selected MC. Its original
                    snapshot stays readable and every copy is marked VOID.
                </p>
                <InputError
                    v-for="key in [
                        'certificate',
                        'lock_version',
                        'expected_branch_id',
                        'idempotency_key',
                        'document_id',
                    ] as const"
                    :key="key"
                    :message="(form.errors as Record<string, string>)[key]"
                />
                <Button
                    v-if="form.errors.lock_version"
                    type="button"
                    variant="outline"
                    @click="
                        open = false;
                        reload();
                    "
                    >Reload history</Button
                >
                <p
                    v-if="form.action === 'void' && !form.change_reason"
                    class="text-sm text-muted-foreground"
                >
                    Pick a reason to continue.
                </p>
                <div class="flex flex-wrap justify-end gap-2">
                    <Button
                        v-if="open"
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        @click="open = false"
                        >Cancel</Button
                    ><Button
                        type="submit"
                        :variant="
                            form.action === 'void' ? 'destructive' : 'default'
                        "
                        :disabled="
                            form.processing ||
                            branchChanged ||
                            (form.action === 'void' && !form.change_reason)
                        "
                        >{{
                            form.processing
                                ? 'Saving…'
                                : form.action === 'void'
                                  ? 'Confirm void'
                                  : 'Save pre-signature MC'
                        }}</Button
                    >
                </div>
            </form>
            <!-- A summary of what was entered on an A4 sheet, not the approved template wording (the server applies that when the MC is issued). -->
            <section
                v-if="form.action !== 'void'"
                class="flex flex-col gap-2"
                data-testid="mc-preview"
                aria-label="Preview"
            >
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold">Live preview</h3>
                    <span class="text-xs text-muted-foreground"
                        >A4 · English</span
                    >
                </div>
                <div
                    class="flex aspect-[210/297] flex-col gap-3 overflow-hidden rounded-xl bg-white p-5 text-[12px] text-neutral-700 shadow-[0_1px_3px_rgba(0,0,0,0.08),0_8px_24px_rgba(0,0,0,0.08)] ring-1 ring-black/5"
                >
                    <div class="border-b border-neutral-200 pb-2">
                        <div
                            class="text-[13px] font-semibold tracking-wide text-neutral-900"
                        >
                            Medical Certificate
                        </div>
                        <div class="text-neutral-500">
                            {{ certificates.visitNumber }}
                        </div>
                    </div>
                    <div>
                        <div class="text-neutral-500">Patient</div>
                        <div class="font-semibold text-neutral-900">
                            {{ certificates.patientName }}
                        </div>
                    </div>
                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 leading-5"
                    >
                        <dt class="text-neutral-500">From</dt>
                        <dd class="font-semibold">
                            {{ formatDate(form.start_date) }}
                        </dd>
                        <dt class="text-neutral-500">To</dt>
                        <dd class="font-semibold">
                            {{ formatDate(form.end_date) }}
                        </dd>
                        <dt class="text-neutral-500">Days</dt>
                        <dd class="font-semibold tabular-nums">{{ days }}</dd>
                    </dl>
                    <div v-if="form.reason && form.reason_consent">
                        Reason: {{ form.reason }}
                    </div>
                    <div class="mt-auto text-xs text-neutral-500">
                        The printed MC uses the approved template. Open "View /
                        print copy" after it is issued.
                    </div>
                </div>
            </section>
        </div>
    </DefineMcForm>

    <component
        :is="embedded ? 'div' : 'main'"
        class="mx-auto flex w-full max-w-[1100px] flex-1 flex-col gap-4"
        :class="embedded ? '' : 'p-4 md:p-6'"
    >
        <header v-if="!embedded" class="flex flex-wrap items-center gap-3">
            <BackLink href="/queue" label="Consultation queue" />
            <div class="flex min-w-0 flex-col gap-0.5">
                <h1 class="text-[19px] font-semibold tracking-[-0.01em]">
                    Medical certificates
                </h1>
                <p
                    v-if="loaded && !branchChanged"
                    class="text-[13px] text-muted-foreground"
                >
                    {{ certificates.patientName }} ·
                    {{ certificates.visitNumber }} · MC only · no charge
                </p>
            </div>
        </header>
        <p class="text-[13px] text-muted-foreground" data-testid="mc-wording">
            Approved wording, English revision 3. Wet-sign the printed MC and
            keep a signed copy.
        </p>
        <p
            v-if="certificates.canIssue && !certificates.credentialVerified"
            role="alert"
            class="rounded-2xl bg-warning-wash p-4 text-sm text-warning-strong"
        >
            Verified professional name and MMC registration are required. Ask
            the authorised credential manager; you cannot verify yourself.
        </p>
        <!-- The save message is the app's toast; a second box said the same thing (page review 23). -->
        <p v-if="!loaded || branchChanged" role="alert">
            Branch changed. Reload this visit before viewing MC history.
        </p>
        <template v-else>
            <section
                v-if="inlineIssue"
                :class="softCard"
                aria-labelledby="mc-issue-title"
                data-testid="mc-inline-issue"
            >
                <h2
                    id="mc-issue-title"
                    class="mb-4 text-base font-semibold tracking-[-0.01em]"
                >
                    Issue MC
                </h2>
                <ReuseMcForm />
            </section>
            <section
                v-else-if="!certificates.documents.length"
                :class="[softCard, 'text-center text-sm text-muted-foreground']"
            >
                No MC yet for this visit. You can issue one while the patient is
                being seen, before checkout.
            </section>
            <section
                v-else
                :class="softCard"
                aria-label="MC history"
                data-testid="mc-timeline"
            >
                <p class="mb-3 text-[13px] text-muted-foreground">
                    One first MC may be issued per consultation. The original
                    issuer may replace the current MC. Voiding it closes this MC
                    chain; another MC cannot be issued for this consultation.
                </p>
                <ol class="relative flex flex-col">
                    <li
                        v-for="(document, index) in certificates.documents"
                        :key="document.id"
                        class="relative flex flex-wrap items-center gap-x-4 gap-y-2 py-3 pl-7"
                        :class="
                            certificates.canPrint
                                ? '-mx-2 cursor-pointer rounded-xl pr-2 hover:bg-muted/40'
                                : ''
                        "
                        @click="
                            openRow(
                                $event,
                                certificates.canPrint
                                    ? `${baseUrl}/${document.id}?print=1`
                                    : null,
                                true,
                            )
                        "
                    >
                        <span
                            v-if="index < certificates.documents.length - 1"
                            class="absolute top-[26px] bottom-[-14px] left-[5px] w-px bg-border"
                            aria-hidden="true"
                        />
                        <span
                            class="absolute top-[20px] left-0 size-[11px] rounded-full ring-4 ring-card"
                            :class="dotClass(document.status)"
                            aria-hidden="true"
                        />
                        <div class="min-w-48 flex-1">
                            <h2 class="font-semibold break-words">
                                {{ document.number }}
                            </h2>
                            <p class="text-[12.5px] text-muted-foreground">
                                Issued
                                <time :datetime="document.issuedAt">{{
                                    formatDateTime(
                                        document.issuedAt,
                                        certificates.branchTimezone,
                                    )
                                }}</time>
                            </p>
                        </div>
                        <span
                            class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                            :class="statusClass(document.status)"
                            >{{
                                statusLabel[document.status] ?? document.status
                            }}</span
                        >
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="certificates.canPrint"
                                as-child
                                variant="outline"
                                size="sm"
                                ><a
                                    :href="`${baseUrl}/${document.id}?print=1`"
                                    target="_blank"
                                    rel="noopener"
                                    >View / print copy<span class="sr-only">
                                        (opens in a new tab)</span
                                    ></a
                                ></Button
                            >
                            <template v-if="document.canCorrect"
                                ><Button
                                    variant="outline"
                                    size="sm"
                                    @click="edit('replace', document)"
                                    >Replace</Button
                                ><Button
                                    variant="outline"
                                    size="sm"
                                    class="text-destructive"
                                    @click="edit('void', document)"
                                    >Void</Button
                                ></template
                            >
                        </div>
                    </li>
                </ol>
                <nav
                    v-if="certificates.page > 1 || certificates.hasMore"
                    class="mt-2 flex flex-wrap items-center gap-2 border-t border-border/60 pt-3"
                    aria-label="MC history pages"
                >
                    <Button
                        v-if="certificates.page > 1"
                        as-child
                        variant="outline"
                        size="sm"
                        ><Link
                            :href="`${baseUrl}?page=${certificates.page - 1}`"
                            >Previous</Link
                        ></Button
                    >
                    <Button
                        v-if="certificates.hasMore"
                        as-child
                        variant="outline"
                        size="sm"
                        ><Link
                            :href="`${baseUrl}?page=${certificates.page + 1}`"
                            >Next</Link
                        ></Button
                    >
                </nav>
                <div class="mt-2 flex justify-end">
                    <Button variant="ghost" size="sm" @click="reload()"
                        >Refresh history</Button
                    >
                </div>
            </section>
        </template>
        <Dialog v-model:open="open"
            ><DialogContent
                class="max-h-[90dvh] overflow-y-auto sm:max-w-xl md:max-w-4xl"
            >
                <DialogHeader
                    ><DialogTitle>{{
                        form.action === 'void'
                            ? 'Void MC'
                            : form.action === 'replace'
                              ? 'Replace MC'
                              : 'Issue MC'
                    }}</DialogTitle
                    ><DialogDescription
                        >Only the original issuer may correct or void. Old
                        content stays immutable. Wording is
                        doctor-approved.</DialogDescription
                    ></DialogHeader
                >
                <ReuseMcForm /> </DialogContent
        ></Dialog>
    </component>
</template>
