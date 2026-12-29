<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import HelpfulInfo from '@/components/billing/HelpfulInfo.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { openRow } from '@/composables/useRowLink';
import { formatDateTime } from '@/lib/presentation';

type Document = {
    id: number;
    number: string;
    status: string;
    issuedAt: string;
    version: number;
    voidToken: string;
};
type Source = {
    token: string;
    patient: { name: string; number: string };
};
type Snapshot = {
    letterhead: {
        details: Record<string, string | null>;
        logo: { url: string } | null;
    };
    doctor: { name: string; mmc: string };
    examDate: string;
    issueDate: string;
    title: string;
    patient: Source['patient'];
    visit: string;
    pages: { text: string; heading: boolean }[][];
    productionApproved?: boolean;
    number: string;
};
const props = defineProps<{
    attendance: {
        visitNumber: string;
        branchId: number;
        timezone: string;
        canIssue: boolean;
        canFirstIssue: boolean;
        canPrint: boolean;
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
        ? router.reload({ only: ['clinical', 'attendance'] })
        : router.reload();
const endpoint = `/visits/${props.attendance.visitNumber}/attendance`;
const source = ref<Source | null>(null);
const preview = ref<Snapshot | null>(null);
const busy = ref(false);
const error = ref('');
const editing = ref(false);
const branchChanged = computed(
    () => page.props.branchContext?.active?.id !== props.attendance.branchId,
);
const blank = () => ({
    expected_branch_id: props.attendance.branchId,
    action: 'issue',
    document_id: null as number | null,
    lock_version: 0,
    source_token: '',
    review_token: '',
    idempotency_key: crypto.randomUUID(),
    language: 'en',
    recipient: '',
    consent: false,
    change_reason: 'details_corrected',
});
const form = reactive(blank());
let controller: AbortController | null = null;
let generation = 0;
function clear() {
    generation++;
    controller?.abort();
    source.value = null;
    preview.value = null;
    editing.value = false;
    error.value = '';
    busy.value = false;
    Object.assign(form, blank());
}
watch(() => page.props.branchContext?.active?.id, clear);
watch(() => props.attendance.branchId, clear);
onBeforeUnmount(clear);
watch(
    () => JSON.stringify({ ...form, review_token: '', idempotency_key: '' }),
    () => {
        preview.value = null;
        form.review_token = '';
        form.idempotency_key = crypto.randomUUID();
    },
);
async function request(path: string, body?: object) {
    const ownGeneration = generation;
    busy.value = true;
    error.value = '';
    controller = new AbortController();

    try {
        const response = await fetch(path, {
            method: body ? 'POST' : 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            signal: controller.signal,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN':
                    document.querySelector<HTMLMetaElement>(
                        'meta[name="csrf-token"]',
                    )?.content ?? '',
            },
            body: body ? JSON.stringify(body) : undefined,
        });
        const payload = await response.json();

        if (ownGeneration !== generation || branchChanged.value) {
            return null;
        }

        if (!response.ok) {
            throw new Error(
                payload.errors
                    ? Object.values(payload.errors).flat().join(' ')
                    : 'Access refused or source unavailable. Reload and review.',
            );
        }

        return payload;
    } catch (failure) {
        if (
            ownGeneration === generation &&
            !(failure instanceof DOMException && failure.name === 'AbortError')
        ) {
            error.value =
                failure instanceof Error ? failure.message : 'Request failed.';
        }

        return null;
    } finally {
        if (ownGeneration === generation) {
            busy.value = false;
        }
    }
}
async function compose(doc: Document | null = null) {
    clear();
    editing.value = true;

    if (doc) {
        Object.assign(form, {
            action: 'replace',
            document_id: doc.id,
            lock_version: doc.version,
        });
    }

    const payload = await request(`${endpoint}/source`);

    if (payload) {
        source.value = payload;
        form.source_token = payload.token;
    }
}
async function prepare() {
    const reviewedInput = JSON.stringify(form);
    const payload = await request(`${endpoint}/preview`, { ...form });

    if (JSON.stringify(form) !== reviewedInput) {
        return;
    }

    if (payload) {
        preview.value = payload.snapshot;
        form.review_token = payload.reviewToken;
    }
}
async function issue() {
    if (!preview.value || !form.review_token || branchChanged.value) {
        return;
    }

    const result = await request(endpoint, { ...form });

    if (result) {
        clear();
        reload();
    }
}
const voiding = ref<Document | null>(null);
// Page review 80 (owner, 8 Dec 2026, layout C): the current letter sits on top, earlier versions below.
const current = computed(
    () =>
        props.attendance.documents.find((doc) => doc.status === 'current') ??
        null,
);
const earlier = computed(() =>
    props.attendance.documents.filter((doc) => doc !== current.value),
);
const issuedAt = (doc: Document) =>
    formatDateTime(doc.issuedAt, props.attendance.timezone);
const helpAbout =
    'Own attendance documents only. It confirms attendance on a date only; it is not a medical certificate.';
const helpTips = [
    'Doctor-approved EN/BM wording.',
    'Pre-signature evidence only; wet-sign paper and retain a signed duplicate. No charge.',
    'Each attendance has its own chain; voiding closes that chain.',
];
watch(
    () => page.props.branchContext?.active?.id,
    () => {
        voiding.value = null;
    },
);
async function voidAttendance() {
    const doc = voiding.value;

    if (!doc) {
        return;
    }

    const result = await request(endpoint, {
        expected_branch_id: props.attendance.branchId,
        action: 'void',
        document_id: doc.id,
        lock_version: doc.version,
        source_token: doc.voidToken,
        idempotency_key: form.idempotency_key,
        change_reason: form.change_reason,
    });

    if (result) {
        voiding.value = null;
        clear();
        reload();
    }
}
</script>

<template>
    <Head v-if="!embedded" title="Time slip" />
    <component
        :is="embedded ? 'div' : 'main'"
        class="w-full space-y-6"
        :class="embedded ? '' : 'px-4 py-4 md:px-5'"
    >
        <header class="flex flex-wrap items-center gap-2.5">
            <BackLink
                v-if="!embedded"
                href="/queue"
                label="Consultation queue"
            />
            <div v-if="!embedded" class="flex min-w-0 flex-col gap-0.5">
                <h1 class="text-[19px] font-semibold tracking-[-0.01em]">
                    Time slip
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    {{ attendance.visitNumber }}
                </p>
            </div>
            <Button
                v-if="attendance.canIssue && attendance.canFirstIssue"
                class="ml-auto"
                :variant="editing || current ? 'outline' : 'default'"
                :disabled="busy || branchChanged"
                @click="compose()"
                >New time slip</Button
            >
        </header>
        <p
            v-if="!attendance.canFirstIssue"
            class="px-1 text-[13px] text-muted-foreground"
        >
            First issue requires Serving, not held, before clinical checkout.
            Reopening does not restore first issue; the original issuer may
            replace or void an existing current attendance.
        </p>
        <p v-if="branchChanged" role="alert">
            Branch changed. Reload this page; loaded content and drafts have
            been cleared.
        </p>
        <p
            v-if="error"
            role="alert"
            class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
        >
            {{ error }}
        </p>
        <Dialog
            :open="editing && !branchChanged"
            @update:open="(value) => !value && clear()"
        >
            <DialogContent class="confirm-card form-card sm:max-w-[1024px]">
                <DialogTitle>Time slip</DialogTitle>
                <ConfirmHero
                    label="Time slip"
                    :value="source?.patient.name"
                    :detail="source?.patient.number"
                />
                <div class="form-panel">
                    <DialogDescription
                        >Doctor-approved wording. Only the original issuer may
                        correct or void.</DialogDescription
                    >
                    <section
                        aria-label="Compose attendance"
                        class="grid min-w-0 gap-6 lg:grid-cols-2 max-lg:[&_button]:min-h-11 max-lg:[&_label:has(input[type=checkbox])]:min-h-11 max-lg:[&_label:has(input[type=checkbox])]:items-center"
                    >
                        <form
                            class="min-w-0 space-y-4"
                            @submit.prevent="prepare"
                        >
                            <h2 class="text-lg font-semibold">
                                {{
                                    form.action === 'replace'
                                        ? 'Replace attendance'
                                        : 'Issue attendance'
                                }}
                            </h2>
                            <p class="text-sm">
                                Only SAVED source data is used. Unsaved clinical
                                work is not copied. No medical details are
                                included. This confirms attendance on a date
                                only; it is not a medical certificate.
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="busy"
                                @click="compose()"
                                >Reload saved source (clears draft)</Button
                            >
                            <template v-if="source">
                                <p class="font-semibold">
                                    {{ source.patient.name }} ·
                                    {{ source.patient.number }}
                                </p>
                                <div class="block">
                                    <span id="language-label">Language</span>
                                    <div
                                        role="group"
                                        aria-labelledby="language-label"
                                        class="mt-1 flex w-fit flex-wrap gap-0.5 rounded-full bg-muted p-[3px]"
                                    >
                                        <SlidingPill />
                                        <button
                                            type="button"
                                            class="min-h-9 rounded-full px-4 text-sm max-lg:min-h-11"
                                            :class="
                                                form.language === 'en'
                                                    ? 'bg-card font-semibold text-foreground shadow-card'
                                                    : 'text-foreground'
                                            "
                                            :aria-pressed="
                                                form.language === 'en'
                                            "
                                            @click="form.language = 'en'"
                                        >
                                            English
                                        </button>
                                        <button
                                            type="button"
                                            class="min-h-9 rounded-full px-4 text-sm max-lg:min-h-11"
                                            :class="
                                                form.language === 'bm'
                                                    ? 'bg-card font-semibold text-foreground shadow-card'
                                                    : 'text-foreground'
                                            "
                                            :aria-pressed="
                                                form.language === 'bm'
                                            "
                                            @click="form.language = 'bm'"
                                        >
                                            Bahasa Melayu
                                        </button>
                                    </div>
                                </div>
                                <label class="block"
                                    ><span
                                        >Intended recipient (optional, maximum
                                        200 characters)</span
                                    >
                                    <input
                                        v-model="form.recipient"
                                        maxlength="200"
                                        class="mt-1 w-full rounded-[10px] border border-input bg-field-fill p-3"
                                    />
                                </label>
                                <p class="text-sm font-semibold">
                                    Do not enter a diagnosis, symptoms or
                                    medical details here.
                                </p>
                                <label
                                    v-if="form.recipient.trim()"
                                    class="flex items-start gap-2"
                                    ><input
                                        v-model="form.consent"
                                        type="checkbox"
                                        required
                                        class="mt-1"
                                    /><span
                                        >I explicitly acknowledge the patient's
                                        agreement to disclosure to the stated
                                        recipient.</span
                                    ></label
                                >
                                <p class="text-sm text-muted-foreground">
                                    A tick does not prove the clinic's
                                    written-consent or guardian procedure was
                                    followed.
                                </p>
                                <label
                                    v-if="form.action === 'replace'"
                                    class="block"
                                    ><span>Correction category</span
                                    ><select
                                        v-model="form.change_reason"
                                        class="mt-1 w-full rounded-[10px] border border-input bg-field-fill p-3"
                                    >
                                        <option value="details_corrected">
                                            Details corrected
                                        </option>
                                        <option value="entered_in_error">
                                            Entered in error
                                        </option>
                                        <option value="patient_request">
                                            Patient request
                                        </option>
                                    </select></label
                                >
                                <div class="flex flex-wrap gap-2">
                                    <Button
                                        type="submit"
                                        :variant="
                                            preview ? 'outline' : 'default'
                                        "
                                        :disabled="busy"
                                        >Preview selected content</Button
                                    >
                                </div>
                            </template>
                        </form>
                        <section
                            aria-label="Attendance preview"
                            class="min-w-0 space-y-3 rounded-2xl bg-muted/50 p-4"
                        >
                            <h2 class="text-lg font-semibold">Preview</h2>
                            <p v-if="!preview" class="text-sm">
                                Preview the exact saved selections and wording
                                before issue.
                            </p>
                            <template v-if="preview"
                                ><article
                                    v-for="(lines, index) in preview.pages"
                                    :key="index"
                                    class="space-y-2 bg-white p-4 text-zinc-900"
                                >
                                    <img
                                        v-if="preview.letterhead.logo"
                                        :src="preview.letterhead.logo.url"
                                        alt="Captured clinic logo"
                                        class="max-h-14 max-w-20 object-contain"
                                    />
                                    <p class="font-bold">
                                        {{
                                            preview.productionApproved
                                                ? ''
                                                : 'DRAFT · '
                                        }}{{ preview.title }}
                                    </p>
                                    <p class="text-xs">
                                        {{
                                            preview.letterhead.details
                                                .clinic_name
                                        }}<br />{{
                                            Object.values(
                                                preview.letterhead.details,
                                            )
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}
                                    </p>
                                    <p class="text-xs">
                                        Attendance date:
                                        {{ preview.examDate }} · Issue date:
                                        {{ preview.issueDate }}<br />{{
                                            preview.doctor.name
                                        }}
                                        · MMC {{ preview.doctor.mmc }}
                                    </p>
                                    <p>
                                        {{ preview.patient.name }} ·
                                        {{ preview.patient.number }}
                                    </p>
                                    <p class="text-xs">
                                        Visit: {{ preview.visit }}
                                    </p>
                                    <p>
                                        PREVIEW — not issued · Page
                                        {{ index + 1 }} /
                                        {{ preview.pages.length }}
                                    </p>
                                    <div
                                        v-for="(line, n) in lines"
                                        :key="n"
                                        class="min-h-4 text-sm break-words whitespace-pre-wrap"
                                        :class="
                                            line.heading ? 'font-semibold' : ''
                                        "
                                    >
                                        {{ line.text }}
                                    </div>
                                </article>
                            </template>
                        </section>
                    </section>
                </div>
                <div class="confirm-actions">
                    <Button type="button" variant="outline" @click="clear()"
                        >Cancel</Button
                    ><Button
                        type="button"
                        :disabled="busy || !preview || !form.review_token"
                        @click="issue"
                        >{{
                            form.action === 'replace'
                                ? 'Issue replacement'
                                : 'Issue attendance'
                        }}</Button
                    >
                </div></DialogContent
            >
        </Dialog>
        <template v-if="!branchChanged">
            <section
                v-if="current"
                aria-label="Current letter"
                class="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                data-testid="attendance-current"
            >
                <div class="min-w-0">
                    <p class="text-[13px] text-muted-foreground">
                        Current letter
                    </p>
                    <p
                        class="text-[22px] leading-tight font-bold tracking-[-0.02em] tabular-nums"
                    >
                        {{ current.number }}
                    </p>
                    <p class="text-[13px] text-muted-foreground">
                        Issued {{ issuedAt(current) }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-2 sm:ml-auto">
                    <Button v-if="attendance.canPrint" as-child
                        ><a
                            :href="`${endpoint}/${current.id}`"
                            target="_blank"
                            rel="noopener"
                            >Print copy</a
                        ></Button
                    >
                    <Button
                        v-if="attendance.canIssue"
                        variant="outline"
                        class="bg-card/70"
                        :disabled="busy"
                        @click="compose(current)"
                        >Replace</Button
                    >
                    <Button
                        v-if="attendance.canIssue"
                        variant="outline"
                        class="bg-card/70"
                        :disabled="busy"
                        @click="voiding = current"
                        >Void</Button
                    >
                </div>
            </section>
            <EmptyState
                v-if="!attendance.documents.length"
                title="No attendance documents issued."
            />
            <section
                v-if="earlier.length"
                aria-label="Attendance history"
                class="space-y-2"
            >
                <h2 class="px-1 text-[13px] font-medium text-muted-foreground">
                    {{ current ? 'Earlier versions' : 'Letters' }}
                </h2>
                <ul
                    class="rounded-2xl bg-card px-2 py-1 shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <li
                        v-for="doc in earlier"
                        :key="doc.id"
                        class="flex flex-wrap items-center gap-x-3 gap-y-2 border-t px-2 py-2.5 first:border-t-0"
                        :class="
                            attendance.canPrint
                                ? 'cursor-pointer rounded-xl hover:bg-muted/40'
                                : ''
                        "
                        data-testid="attendance-row"
                        @click="
                            openRow(
                                $event,
                                attendance.canPrint
                                    ? `${endpoint}/${doc.id}`
                                    : null,
                                true,
                            )
                        "
                    >
                        <div class="min-w-0 flex-1 max-sm:basis-full">
                            <h3 class="text-[14px] font-semibold tabular-nums">
                                {{ doc.number }}
                            </h3>
                            <p class="text-xs text-muted-foreground">
                                Issued {{ issuedAt(doc) }}
                            </p>
                        </div>
                        <StatusBadge
                            :status="doc.status"
                            :tone="
                                doc.status === 'current' ? 'success' : 'neutral'
                            "
                        />
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="attendance.canPrint"
                                as-child
                                variant="outline"
                                size="sm"
                                ><a
                                    :href="`${endpoint}/${doc.id}`"
                                    target="_blank"
                                    rel="noopener"
                                    >Print copy</a
                                ></Button
                            ><Button
                                v-if="
                                    attendance.canIssue &&
                                    doc.status === 'current'
                                "
                                variant="outline"
                                size="sm"
                                :disabled="busy"
                                @click="compose(doc)"
                                >Replace</Button
                            ><Button
                                v-if="
                                    attendance.canIssue &&
                                    doc.status === 'current'
                                "
                                variant="outline"
                                size="sm"
                                :disabled="busy"
                                @click="voiding = doc"
                                >Void</Button
                            >
                        </div>
                    </li>
                </ul>
            </section>
            <nav
                v-if="attendance.page > 1 || attendance.hasMore"
                aria-label="Attendance pages"
                class="flex gap-2"
            >
                <Button
                    v-if="attendance.page > 1"
                    as-child
                    variant="outline"
                    size="sm"
                    ><a :href="`${endpoint}?page=${attendance.page - 1}`"
                        >Previous</a
                    ></Button
                ><Button
                    v-if="attendance.hasMore"
                    as-child
                    variant="outline"
                    size="sm"
                    ><a :href="`${endpoint}?page=${attendance.page + 1}`"
                        >Next</a
                    ></Button
                >
            </nav>
            <HelpfulInfo :about="helpAbout" :tips="helpTips" />
        </template>
        <OperationalConfirmDialog
            :open="!!voiding && !branchChanged"
            title="Void this time slip?"
            description="This closes this attendance's chain. The retained evidence cannot be deleted."
            :hero="{
                label: 'Time slip',
                value: voiding?.number,
                detail: `Visit ${attendance.visitNumber}`,
            }"
            confirm-label="Confirm void"
            destructive
            :processing="busy"
            @update:open="(value) => !value && (voiding = null)"
            @confirm="voidAttendance"
        >
            <label class="block text-sm"
                ><span>Category</span
                ><select
                    v-model="form.change_reason"
                    class="mt-1 block w-full rounded-[10px] border border-input bg-field-fill p-3"
                >
                    <option value="details_corrected">Details corrected</option>
                    <option value="entered_in_error">Entered in error</option>
                    <option value="patient_request">Patient request</option>
                </select></label
            >
        </OperationalConfirmDialog>
    </component>
</template>
