<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';

/**
 * PNL-MED-1 (owner, 15 Dec 2026): one Panel medicine list. Draft: upload the sheets (an upload replaces that sheet)
 * and send it. Waiting: someone who did not prepare it approves it from a date, or rejects it. What changed is
 * compared, line by line, with the list in force before it.
 */
type Status = 'draft' | 'waiting' | 'approved' | 'rejected' | 'discarded';
type Tab = 'added' | 'changed' | 'removed';
type Change = {
    key: string;
    sheet: string;
    code: string | null;
    name: string;
    strength: string | null;
    diagnosis: string | null;
    limits: string[];
    fields: { label: string; before: string; after: string }[];
};

const props = defineProps<{
    branch: { id: number };
    list: {
        id: string;
        panel: string;
        month: string;
        monthStart: string;
        status: Status;
        statusLabel: string;
        lockVersion: number;
        effectiveFrom: string | null;
        createdBy: string;
        submittedBy: string | null;
        submittedAt: string | null;
        decidedBy: string | null;
        decidedAt: string | null;
        decisionNote: string | null;
    };
    base: { id: string; month: string; effectiveFrom: string | null } | null;
    uploaded: {
        sheet: string;
        label: string;
        fileName: string;
        lines: number;
        uploadedBy: string;
        uploadedAt: string | null;
    }[];
    summary: {
        sheet: string;
        label: string;
        uploaded: boolean;
        lines: number;
        baseLines: number;
        added: number;
        changed: number;
        removed: number;
    }[];
    tab: Tab;
    sheet: string | null;
    changes: Change[];
    pagination: { page: number; pages: number; total: number };
    sheets: { key: string; panel: string; title: string; columns: string[] }[];
    can: {
        upload: boolean;
        submit: boolean;
        discard: boolean;
        withdraw: boolean;
        decide: boolean;
        preparedByMe: boolean;
    };
}>();

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const errorMessages = computed(() => [
    ...new Set(
        Object.values(errors.value).filter((message): message is string =>
            Boolean(message),
        ),
    ),
]);

const url = `/panel-medicine-lists/${props.list.id}`;
const busy = ref(false);
const stamp = () => ({
    expected_branch_id: props.branch.id,
    lock_version: props.list.lockVersion,
});
const post = (
    action: string,
    data: Record<string, unknown> = {},
    after?: () => void,
) => {
    busy.value = true;
    router.post(
        `${url}/${action}`,
        { ...stamp(), ...data },
        {
            preserveScroll: true,
            onSuccess: () => after?.(),
            onFinish: () => (busy.value = false),
        },
    );
};

// Upload one sheet.
const upload = reactive<{ sheet: string; file: File | null }>({
    sheet: '',
    file: null,
});
const fileInput = ref<HTMLInputElement | null>(null);
const sendUpload = () => {
    if (upload.sheet === '' || upload.file === null) {
        return;
    }

    busy.value = true;
    router.post(
        `${url}/sheets`,
        { ...stamp(), sheet: upload.sheet, file: upload.file },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                upload.file = null;

                if (fileInput.value) {
                    fileInput.value.value = '';
                }
            },
            onFinish: () => (busy.value = false),
        },
    );
};
const sheetOptions = computed(() => [
    { value: '', label: 'Choose the sheet' },
    ...props.sheets.map((s) => ({
        value: s.key,
        label: `${s.panel} · ${s.title}`,
    })),
]);
const chosenColumns = computed(
    () => props.sheets.find((s) => s.key === upload.sheet)?.columns ?? [],
);

// What changed.
const totals = computed(() =>
    props.summary.reduce(
        (sum, s) => ({
            added: sum.added + s.added,
            changed: sum.changed + s.changed,
            removed: sum.removed + s.removed,
        }),
        { added: 0, changed: 0, removed: 0 },
    ),
);
const visit = (query: Record<string, string | number | null>) =>
    router.get(
        url,
        Object.fromEntries(
            Object.entries({
                tab: props.tab,
                sheet: props.sheet,
                ...query,
            }).filter(([, v]) => v !== null && v !== ''),
        ),
        { preserveScroll: true, preserveState: true, replace: true },
    );
const missingSheets = computed(() =>
    props.summary.filter((s) => !s.uploaded && s.baseLines > 0),
);

// Decisions.
const approveOpen = ref(false);
const rejectOpen = ref(false);
const discardOpen = ref(false);
const effectiveFrom = ref(props.list.monthStart);
const note = ref('');
const tone = (status: Status) =>
    (
        ({
            draft: 'neutral',
            waiting: 'warning',
            approved: 'success',
            rejected: 'danger',
            discarded: 'neutral',
        }) as const
    )[status];
</script>

<template>
    <Head :title="`${list.panel} medicine list`" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <header class="flex items-center gap-3">
            <BackLink
                href="/panel-medicine-lists"
                label="Panel medicine lists"
            />
            <div class="min-w-0">
                <h1
                    class="truncate text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                >
                    {{ list.panel }} · {{ list.month }}
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    <StatusBadge
                        :status="list.status"
                        :label="list.statusLabel"
                        :tone="tone(list.status)"
                    />
                    <span v-if="list.effectiveFrom" class="ml-2"
                        >Applies from {{ list.effectiveFrom }}</span
                    >
                </p>
            </div>
        </header>
        <PanelHubTabs hub="setup" current="medicines" />

        <p
            v-for="message in errorMessages"
            :key="message"
            class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
            role="alert"
        >
            {{ message }}
        </p>
        <p
            v-if="list.decisionNote"
            class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
            data-testid="reject-note"
        >
            Rejected by {{ list.decidedBy }}: {{ list.decisionNote }}
        </p>

        <section
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]"
        >
            <div class="grid min-w-0 gap-4">
                <!-- Per sheet: lines now and in the list before, and what changed. -->
                <div
                    class="min-w-0 overflow-hidden rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <div class="px-4 pt-3 pb-2">
                        <h2 class="text-base font-semibold">What changed</h2>
                        <p class="text-[13px] text-muted-foreground">
                            {{
                                base
                                    ? `Compared with the ${base.month} list (from ${base.effectiveFrom}).`
                                    : 'This is the first list for this Panel, so every line is new.'
                            }}
                        </p>
                    </div>
                    <EmptyState
                        v-if="summary.length === 0"
                        title="No sheets yet"
                        description="Upload the Panel's sheets as CSV."
                    />
                    <table v-else class="w-full table-fixed text-sm">
                        <thead
                            class="bg-muted/60 text-left text-xs text-muted-foreground"
                        >
                            <tr>
                                <th class="w-[40%] px-4 py-2 font-medium">
                                    Sheet
                                </th>
                                <th class="px-3 py-2 text-right font-medium">
                                    Lines
                                </th>
                                <th class="px-3 py-2 text-right font-medium">
                                    Added
                                </th>
                                <th class="px-3 py-2 text-right font-medium">
                                    Changed
                                </th>
                                <th class="px-3 py-2 text-right font-medium">
                                    Removed
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in summary"
                                :key="row.sheet"
                                class="border-t border-border/60"
                                data-testid="sheet-summary"
                            >
                                <td
                                    class="truncate px-4 py-2"
                                    :title="row.label"
                                >
                                    {{ row.label }}
                                    <span
                                        v-if="!row.uploaded"
                                        class="block text-xs text-warning-strong"
                                        >Not uploaded</span
                                    >
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums">
                                    {{ row.lines }}
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums">
                                    {{ row.added }}
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums">
                                    {{ row.changed }}
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums">
                                    {{ row.removed }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p
                        v-if="
                            missingSheets.length > 0 &&
                            list.status !== 'approved'
                        "
                        class="mx-4 mb-3 rounded-xl bg-warning-wash px-3 py-2 text-[13px] text-warning-strong"
                        data-testid="missing-sheets"
                    >
                        Not uploaded:
                        {{ missingSheets.map((s) => s.label).join(', ') }}.
                        Their lines stop applying when this list is approved,
                        unless you upload them.
                    </p>
                </div>

                <div
                    v-if="summary.length > 0"
                    class="min-w-0 overflow-hidden rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <div
                        class="flex flex-wrap items-center gap-3 px-4 pt-3 pb-2"
                    >
                        <OperationalTabs
                            variant="pill"
                            class="w-fit max-w-full rounded-full bg-muted p-0.75"
                            :model-value="tab"
                            label="What changed"
                            :tabs="[
                                {
                                    value: 'added',
                                    label: 'Added',
                                    count: totals.added,
                                },
                                {
                                    value: 'changed',
                                    label: 'Changed',
                                    count: totals.changed,
                                },
                                {
                                    value: 'removed',
                                    label: 'Removed',
                                    count: totals.removed,
                                },
                            ]"
                            @update:model-value="
                                (value) =>
                                    visit({ tab: String(value), page: null })
                            "
                        />
                        <div class="w-60 max-w-full">
                            <OperationalSelect
                                :model-value="sheet ?? ''"
                                :options="[
                                    { value: '', label: 'All sheets' },
                                    ...summary.map((s) => ({
                                        value: s.sheet,
                                        label: s.label,
                                    })),
                                ]"
                                label="Sheet"
                                trigger-class="h-9 w-full min-w-0"
                                @update:model-value="
                                    (value) =>
                                        visit({
                                            sheet: String(value),
                                            page: null,
                                        })
                                "
                            />
                        </div>
                    </div>
                    <EmptyState
                        v-if="changes.length === 0"
                        title="Nothing here"
                        description="No lines in this group."
                    />
                    <ul v-else class="divide-y divide-border/60 text-sm">
                        <li
                            v-for="row in changes"
                            :key="row.key"
                            class="grid gap-1 px-4 py-2.5"
                            data-testid="change-row"
                        >
                            <div
                                class="flex min-w-0 flex-wrap items-baseline gap-x-2"
                            >
                                <span
                                    class="truncate font-medium"
                                    :title="row.name"
                                    >{{ row.name }}</span
                                >
                                <span
                                    v-if="row.strength"
                                    class="text-muted-foreground"
                                    >{{ row.strength }}</span
                                >
                                <span
                                    v-if="row.code"
                                    class="font-mono text-xs text-muted-foreground"
                                    >{{ row.code }}</span
                                >
                                <span
                                    class="ml-auto text-xs text-muted-foreground"
                                    >{{ row.sheet }}</span
                                >
                            </div>
                            <p
                                v-if="row.diagnosis"
                                class="text-xs text-muted-foreground"
                            >
                                Diagnosis: {{ row.diagnosis }}
                            </p>
                            <p
                                v-if="
                                    row.fields.length === 0 &&
                                    row.limits.length > 0
                                "
                                class="text-xs text-muted-foreground"
                            >
                                {{ row.limits.join(' · ') }}
                            </p>
                            <p
                                v-for="field in row.fields"
                                :key="field.label"
                                class="text-xs"
                            >
                                <span class="text-muted-foreground"
                                    >{{ field.label }}:</span
                                >
                                <span
                                    class="line-through decoration-muted-foreground/60"
                                >
                                    {{ field.before }}</span
                                >
                                →
                                <span class="font-medium">{{
                                    field.after
                                }}</span>
                            </p>
                        </li>
                    </ul>
                    <CompactPagination
                        v-if="pagination.pages > 1"
                        :current-page="pagination.page"
                        :last-page="pagination.pages"
                        :total="pagination.total"
                        @change="(p: number) => visit({ page: p })"
                    />
                </div>
            </div>

            <aside class="grid gap-4">
                <form
                    v-if="can.upload"
                    class="grid gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    data-testid="upload-sheet"
                    @submit.prevent="sendUpload"
                >
                    <h2 class="text-base font-semibold">Upload a sheet</h2>
                    <div class="grid gap-1 text-[13px] font-medium">
                        <span id="pml-sheet-label">Sheet *</span>
                        <OperationalSelect
                            :model-value="upload.sheet"
                            :options="sheetOptions"
                            label="Sheet"
                            labelledby="pml-sheet-label"
                            trigger-class="h-9 w-full min-w-0"
                            @update:model-value="
                                (value) => (upload.sheet = String(value))
                            "
                        />
                        <span
                            v-if="chosenColumns.length > 0"
                            class="text-xs font-normal text-muted-foreground"
                            >Columns: {{ chosenColumns.join(', ') }}</span
                        >
                    </div>
                    <label class="grid gap-1 text-[13px] font-medium">
                        <span>CSV file *</span>
                        <input
                            ref="fileInput"
                            type="file"
                            accept=".csv,text/csv"
                            class="text-sm file:mr-3 file:rounded-full file:border-0 file:bg-muted file:px-3 file:py-1.5 file:text-sm"
                            @change="
                                (e) =>
                                    (upload.file =
                                        (e.target as HTMLInputElement)
                                            .files?.[0] ?? null)
                            "
                        />
                        <span class="text-xs font-normal text-muted-foreground"
                            >Uploading a sheet again replaces it.</span
                        >
                    </label>
                    <Button
                        type="submit"
                        :disabled="
                            busy || upload.sheet === '' || upload.file === null
                        "
                        >{{ busy ? 'Uploading…' : 'Upload' }}</Button
                    >
                </form>

                <a
                    v-if="uploaded.length > 0"
                    :href="`/panel-medicine-lists/${list.id}/match`"
                    class="grid gap-0.5 rounded-2xl bg-card p-4 text-[13px] shadow-card hover:bg-muted/40 dark:ring-1 dark:ring-white/5"
                    data-testid="match-link"
                >
                    <span class="text-base font-semibold"
                        >Match lines to our medicines</span
                    >
                    <span class="text-muted-foreground"
                        >Each line is matched once and kept for every month.
                        Lines not matched give no warning.</span
                    >
                </a>

                <section
                    class="grid gap-2 rounded-2xl bg-card p-4 text-[13px] shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <h2 class="text-base font-semibold">Sheets in this list</h2>
                    <p
                        v-if="uploaded.length === 0"
                        class="text-muted-foreground"
                    >
                        None yet.
                    </p>
                    <div
                        v-for="item in uploaded"
                        :key="item.sheet"
                        class="grid"
                        data-testid="uploaded-sheet"
                    >
                        <span class="font-medium">{{ item.label }}</span>
                        <span
                            class="truncate text-xs text-muted-foreground"
                            :title="item.fileName"
                            >{{ item.fileName }} · {{ item.lines }} lines ·
                            {{ item.uploadedBy }}, {{ item.uploadedAt }}</span
                        >
                    </div>
                    <dl class="mt-2 grid gap-0.5 text-xs text-muted-foreground">
                        <div>Started by {{ list.createdBy }}</div>
                        <div v-if="list.submittedBy">
                            Sent by {{ list.submittedBy }},
                            {{ list.submittedAt }}
                        </div>
                        <div v-if="list.decidedBy">
                            {{ list.statusLabel }} by {{ list.decidedBy }},
                            {{ list.decidedAt }}
                        </div>
                    </dl>
                </section>

                <section
                    v-if="
                        can.submit ||
                        can.discard ||
                        can.withdraw ||
                        can.decide ||
                        (list.status === 'waiting' && can.preparedByMe)
                    "
                    class="grid gap-2 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    data-testid="list-actions"
                >
                    <Button
                        v-if="can.submit"
                        :disabled="busy"
                        @click="post('submit')"
                        >Send for approval</Button
                    >
                    <Button
                        v-if="can.withdraw"
                        variant="outline"
                        :disabled="busy"
                        @click="post('withdraw')"
                        >Take back to draft</Button
                    >
                    <p
                        v-if="
                            list.status === 'waiting' &&
                            can.preparedByMe &&
                            !can.decide
                        "
                        class="text-[13px] text-muted-foreground"
                    >
                        You prepared this list. A Finance Officer or the
                        Director who did not prepare it approves it.
                    </p>
                    <template v-if="can.decide">
                        <Button :disabled="busy" @click="approveOpen = true"
                            >Approve</Button
                        >
                        <Button
                            variant="outline"
                            :disabled="busy"
                            @click="rejectOpen = true"
                            >Reject</Button
                        >
                    </template>
                    <Button
                        v-if="can.discard"
                        variant="ghost"
                        :disabled="busy"
                        @click="discardOpen = true"
                        >Discard draft</Button
                    >
                </section>
            </aside>
        </section>

        <OperationalConfirmDialog
            v-model:open="approveOpen"
            title="Approve this list?"
            description="It applies to Panel visits from the date you choose."
            :hero="{
                label: 'Medicine list',
                value: list.month,
                detail: list.panel,
            }"
            confirm-label="Approve"
            :processing="busy"
            :confirm-disabled="effectiveFrom === ''"
            @confirm="
                post(
                    'approve',
                    { effective_from: effectiveFrom },
                    () => (approveOpen = false),
                )
            "
        >
            <label class="grid gap-1 text-[13px] font-medium">
                <span>Applies from *</span>
                <DateField id="pml-effective-from" v-model="effectiveFrom" />
                <span
                    v-if="errors.effective_from"
                    class="text-xs font-normal text-destructive"
                    >{{ errors.effective_from }}</span
                >
            </label>
        </OperationalConfirmDialog>
        <OperationalConfirmDialog
            v-model:open="rejectOpen"
            title="Reject this list?"
            description="The Panel Officer sees your reason and starts a new list."
            :hero="{
                label: 'Medicine list',
                value: list.month,
                detail: list.panel,
            }"
            confirm-label="Reject"
            destructive
            :processing="busy"
            :confirm-disabled="note.trim().length < 3"
            @confirm="post('reject', { note }, () => (rejectOpen = false))"
        >
            <label class="grid gap-1 text-[13px] font-medium">
                <span>Reason *</span>
                <Textarea v-model="note" maxlength="500" rows="3" />
                <span class="text-xs font-normal text-muted-foreground"
                    >3 to 500 characters. No patient details.</span
                >
            </label>
        </OperationalConfirmDialog>
        <OperationalConfirmDialog
            v-model:open="discardOpen"
            title="Discard this draft?"
            description="The draft is closed and kept as history. You can start a new list."
            :hero="{
                label: 'Medicine list',
                value: list.month,
                detail: list.panel,
            }"
            confirm-label="Discard draft"
            destructive
            :processing="busy"
            @confirm="post('discard', {}, () => (discardOpen = false))"
        />
    </main>
</template>
