<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, reactive, ref } from 'vue';
import BoardDialogFrame from '@/components/board/BoardDialogFrame.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { CompactPagination } from '@/components/ui/pagination';
import { EmptyState } from '@/components/ui/state';
import { Textarea } from '@/components/ui/textarea';
import type ListsPage from '@/pages/PanelMedicineLists/Index.vue';

// Lazy: a page imported statically by another page loses its own Vite manifest entry, so a full load of it fails.
const MedicineLists = defineAsyncComponent(
    () => import('@/pages/PanelMedicineLists/Index.vue'),
);

/**
 * PNL-MED-1 (owner, 15 Dec 2026): one Panel medicine list. Draft: upload the sheets (an upload replaces that sheet)
 * and send it. Waiting: someone who did not prepare it approves it from a date, or rejects it. What changed is
 * compared, line by line, with the list in force before it.
 * Billing and Panel page 9 (owner, 28 Dec 2026): the prototype's pop-up over the lists.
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
    /** The lists page this pop-up opens over (deferred). */
    behind?: InstanceType<typeof ListsPage>['$props'] | null;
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
const uploadOpen = ref(false);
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
                upload.sheet = '';
                upload.file = null;
                uploadOpen.value = false;
            },
            onFinish: () => (busy.value = false),
        },
    );
};
const chosenColumns = computed(
    () => props.sheets.find((s) => s.key === upload.sheet)?.columns ?? [],
);

// What changed.
const totals = computed(() =>
    props.summary
        .filter((s) => props.sheet === null || s.sheet === props.sheet)
        .reduce(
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
const tabs = computed(() => [
    { value: 'added', label: 'Added', count: totals.value.added },
    { value: 'changed', label: 'Changed', count: totals.value.changed },
    { value: 'removed', label: 'Removed', count: totals.value.removed },
]);
// A click on a sheet shows that sheet's lines, starting with the ones that changed.
const openSheet = (row: (typeof props.summary)[number]) =>
    visit({
        sheet: row.sheet,
        tab: row.changed ? 'changed' : row.added ? 'added' : 'removed',
        page: null,
    });
const missingSheets = computed(() =>
    props.summary.filter((s) => !s.uploaded && s.baseLines > 0),
);

// Decisions.
const approveOpen = ref(false);
const rejectOpen = ref(false);
const discardOpen = ref(false);
const effectiveFrom = ref(props.list.monthStart);
const note = ref('');
const submitOpen = ref(false);
const withdrawOpen = ref(false);
const dialogOpen = computed(
    () =>
        uploadOpen.value ||
        approveOpen.value ||
        rejectOpen.value ||
        discardOpen.value ||
        submitOpen.value ||
        withdrawOpen.value,
);
const dialogError = computed(() => errorMessages.value.join(' '));
const chip: Record<Status, string> = {
    draft: 'bg-muted text-muted-foreground',
    waiting: 'bg-warning-wash text-warning-strong',
    approved: 'bg-success-wash text-success',
    rejected: 'bg-destructive/10 text-destructive',
    discarded: 'bg-muted text-muted-foreground',
};

const card =
    'min-w-0 space-y-3 rounded-[20px] bg-card p-4 shadow-[0_1px_4px_rgba(16,24,40,0.1)] dark:ring-1 dark:ring-white/10';
const box =
    'h-11 w-full rounded-[10px] border-0 !border-[1px] border-[#d2d2d7] bg-card px-3 text-[15px] font-normal outline-none focus-visible:border-primary dark:border-white/15';
const footerButton = 'h-11 rounded-full px-5 font-semibold';
</script>

<template>
    <Head :title="`${list.panel} medicine list`" />
    <BoardDialogFrame close-href="/panel-medicine-lists" width="980px">
        <template v-if="behind" #backdrop>
            <MedicineLists v-bind="behind" backdrop />
        </template>
    </BoardDialogFrame>
    <main class="p-0!" data-testid="medicine-list">
        <header
            class="sticky top-0 z-10 flex items-start gap-3 bg-card px-6 pt-5 pb-3"
        >
            <div class="min-w-0 flex-1">
                <h1
                    class="text-[20px] font-bold tracking-[-0.01em] wrap-anywhere"
                >
                    {{ list.panel }} · {{ list.month }}
                </h1>
                <p
                    class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13.5px] text-muted-foreground"
                >
                    Panel medicine lists
                    <span
                        class="rounded-full px-2.5 py-0.5 text-[12.5px] font-semibold"
                        :class="chip[list.status]"
                        >{{ list.statusLabel }}</span
                    >
                    <span v-if="list.effectiveFrom"
                        >Applies from {{ list.effectiveFrom }}</span
                    >
                </p>
            </div>
            <Link
                href="/panel-medicine-lists"
                class="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-muted text-lg hover:bg-muted/70"
                aria-label="Close"
                >×</Link
            >
        </header>

        <div class="space-y-4 px-6 pt-1 pb-5">
            <template v-if="!dialogOpen">
                <p
                    v-for="message in errorMessages"
                    :key="message"
                    class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    role="alert"
                >
                    {{ message }}
                </p>
            </template>
            <p
                v-if="list.decisionNote"
                class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                data-testid="reject-note"
            >
                Rejected by {{ list.decidedBy }}: {{ list.decisionNote }}
            </p>

            <!-- Per sheet: lines now, and what changed against the list before. -->
            <section :class="card">
                <div>
                    <h2 class="text-[16px] font-semibold">What changed</h2>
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
                <table v-else class="w-full table-fixed text-[13.5px]">
                    <thead
                        class="text-left text-[12.5px] text-muted-foreground max-md:text-[12px]"
                    >
                        <tr>
                            <th
                                class="w-[36%] px-2 py-2 font-medium max-md:w-[28%] max-md:px-0.5"
                            >
                                Sheet
                            </th>
                            <th class="px-2 py-2 font-medium max-md:px-1">
                                Lines
                            </th>
                            <th class="px-2 py-2 font-medium max-md:px-1">
                                Added
                            </th>
                            <th class="px-2 py-2 font-medium max-md:px-1">
                                Changed
                            </th>
                            <th class="px-2 py-2 font-medium max-md:px-1">
                                Removed
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in summary"
                            :key="row.sheet"
                            class="relative border-t border-border/60 hover:bg-muted/40"
                            data-testid="sheet-summary"
                        >
                            <td class="px-2 py-3 font-semibold max-md:px-1">
                                <button
                                    type="button"
                                    class="text-left wrap-anywhere after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-ring"
                                    @click="openSheet(row)"
                                >
                                    {{ row.label }}
                                </button>
                                <span
                                    v-if="!row.uploaded"
                                    class="block text-[12px] font-normal text-warning-strong md:hidden"
                                    >Not uploaded</span
                                >
                            </td>
                            <td class="px-2 py-3 tabular-nums max-md:px-1">
                                <span
                                    v-if="!row.uploaded"
                                    class="text-warning-strong max-md:hidden"
                                    >Not uploaded</span
                                >
                                <template v-else>{{ row.lines }}</template>
                            </td>
                            <td class="px-2 py-3 tabular-nums max-md:px-1">
                                {{ row.added }}
                            </td>
                            <td class="px-2 py-3 tabular-nums max-md:px-1">
                                {{ row.changed }}
                            </td>
                            <td class="px-2 py-3 tabular-nums max-md:px-1">
                                {{ row.removed }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p
                    v-if="
                        missingSheets.length > 0 && list.status !== 'approved'
                    "
                    class="rounded-xl bg-warning-wash px-3 py-2 text-[13px] text-warning-strong"
                    data-testid="missing-sheets"
                >
                    Not uploaded:
                    {{ missingSheets.map((s) => s.label).join(', ') }}. Their
                    lines stop applying when this list is approved, unless you
                    upload them.
                </p>
            </section>

            <section v-if="summary.length > 0" :class="card">
                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        v-for="item in tabs"
                        :key="item.value"
                        type="button"
                        variant="outline"
                        class="h-10 rounded-full px-4 font-semibold"
                        :class="
                            tab === item.value &&
                            'border-foreground! bg-foreground! text-background! hover:bg-foreground/90!'
                        "
                        :aria-pressed="tab === item.value"
                        @click="visit({ tab: item.value, page: null })"
                    >
                        {{ item.label }}
                        <span
                            v-if="item.count"
                            class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1.5 text-[12px] font-semibold text-primary-foreground tabular-nums"
                            >{{ item.count }}</span
                        >
                    </Button>
                    <select
                        :value="sheet ?? ''"
                        aria-label="Sheet"
                        :class="box"
                        class="h-10! w-auto! max-w-full sm:ml-auto"
                        @change="
                            visit({
                                sheet: ($event.target as HTMLSelectElement)
                                    .value,
                                page: null,
                            })
                        "
                    >
                        <option value="">All sheets</option>
                        <option
                            v-for="s in summary"
                            :key="s.sheet"
                            :value="s.sheet"
                        >
                            {{ s.label }}
                        </option>
                    </select>
                </div>
                <EmptyState
                    v-if="changes.length === 0"
                    title="Nothing here"
                    description="No lines in this group."
                />
                <table v-else class="w-full table-fixed text-[13.5px]">
                    <thead
                        class="text-left text-[12.5px] text-muted-foreground"
                    >
                        <tr>
                            <th class="w-[46%] px-2 py-2 font-medium">Line</th>
                            <template v-if="tab === 'changed'">
                                <th class="px-2 py-2 font-medium">Was</th>
                                <th class="px-2 py-2 font-medium">Now</th>
                            </template>
                            <th v-else class="px-2 py-2 font-medium">Limits</th>
                        </tr>
                    </thead>
                    <tbody
                        v-for="row in changes"
                        :key="row.key"
                        class="border-t border-border/60"
                        data-testid="change-row"
                    >
                        <tr
                            v-for="(field, index) in row.fields.length > 0
                                ? row.fields
                                : [null]"
                            :key="index"
                            class="align-top"
                        >
                            <td
                                v-if="index === 0"
                                :rowspan="Math.max(1, row.fields.length)"
                                class="px-2 py-2.5"
                            >
                                <span class="font-semibold wrap-anywhere"
                                    >{{ row.name
                                    }}<template v-if="row.strength">
                                        {{ row.strength }}</template
                                    ></span
                                >
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{
                                        [row.code, row.sheet]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}</span
                                >
                                <span
                                    v-if="row.diagnosis"
                                    class="block text-[12.5px] text-muted-foreground"
                                    >Diagnosis: {{ row.diagnosis }}</span
                                >
                            </td>
                            <template v-if="field">
                                <td class="px-2 py-2.5 wrap-anywhere">
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ field.label }}</span
                                    >{{ field.before }}
                                </td>
                                <td
                                    class="px-2 py-2.5 font-semibold wrap-anywhere"
                                >
                                    <span
                                        class="block text-[12.5px] font-normal text-muted-foreground"
                                        >{{ field.label }}</span
                                    >{{ field.after }}
                                </td>
                            </template>
                            <td v-else class="px-2 py-2.5">
                                {{ row.limits.join(' · ') || '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <CompactPagination
                    v-if="pagination.pages > 1"
                    :current-page="pagination.page"
                    :last-page="pagination.pages"
                    :total="pagination.total"
                    @change="(p: number) => visit({ page: p })"
                />
            </section>

            <section :class="card">
                <h2 class="text-[16px] font-semibold">Sheets in this list</h2>
                <p
                    v-if="uploaded.length === 0"
                    class="text-[13px] text-muted-foreground"
                >
                    None yet.
                </p>
                <div
                    v-for="item in uploaded"
                    :key="item.sheet"
                    class="text-[13.5px]"
                    data-testid="uploaded-sheet"
                >
                    <span class="font-medium">{{ item.label }}</span>
                    <span
                        class="block text-[12.5px] wrap-anywhere text-muted-foreground"
                        >{{ item.fileName }} · {{ item.lines }} lines ·
                        {{ item.uploadedBy }}, {{ item.uploadedAt }}</span
                    >
                </div>
                <p class="text-[12.5px] text-muted-foreground">
                    Started by {{ list.createdBy
                    }}<template v-if="list.submittedBy">
                        · Sent by {{ list.submittedBy }},
                        {{ list.submittedAt }}</template
                    ><template v-if="list.decidedBy">
                        · {{ list.statusLabel }} by {{ list.decidedBy }},
                        {{ list.decidedAt }}</template
                    >
                </p>
                <p
                    v-if="
                        list.status === 'waiting' &&
                        can.preparedByMe &&
                        !can.decide
                    "
                    class="rounded-xl bg-warning-wash px-3 py-2 text-[13px] text-warning-strong"
                >
                    You prepared this list. A Finance Officer or the Director
                    who did not prepare it approves it.
                </p>
            </section>

            <section
                v-if="uploaded.length > 0"
                :class="card"
                class="flex flex-wrap items-center justify-between gap-3 space-y-0"
            >
                <div class="min-w-0 flex-1 basis-60">
                    <h2 class="text-[16px] font-semibold">
                        Match lines to our medicines
                    </h2>
                    <p class="text-[13px] text-muted-foreground">
                        Each line is matched once and kept for every month.
                        Lines not matched give no warning.
                    </p>
                </div>
                <Link
                    v-if="uploaded.length > 0"
                    :href="`/panel-medicine-lists/${list.id}/match`"
                    class="inline-flex h-10 items-center rounded-full border border-input bg-card px-4 text-sm font-semibold hover:bg-muted/60"
                    data-testid="match-link"
                    >Match lines</Link
                >
            </section>
        </div>

        <footer
            class="sticky bottom-0 z-10 flex flex-wrap justify-end gap-2 border-t bg-card px-6 py-4"
            data-testid="list-actions"
        >
            <Button variant="outline" as-child :class="footerButton"
                ><Link href="/panel-medicine-lists">Close</Link></Button
            >
            <Button
                v-if="can.upload"
                type="button"
                variant="outline"
                :class="footerButton"
                :disabled="busy"
                @click="uploadOpen = true"
                >Upload a sheet</Button
            >
            <Button
                v-if="can.submit"
                type="button"
                :class="footerButton"
                :disabled="busy"
                @click="submitOpen = true"
                >Send for approval</Button
            >
            <Button
                v-if="can.withdraw"
                type="button"
                variant="outline"
                :class="footerButton"
                :disabled="busy"
                @click="withdrawOpen = true"
                >Take back to draft</Button
            >
            <template v-if="can.decide">
                <Button
                    type="button"
                    :class="footerButton"
                    :disabled="busy"
                    @click="approveOpen = true"
                    >Approve</Button
                >
                <Button
                    type="button"
                    variant="outline"
                    :class="footerButton"
                    class="text-destructive"
                    :disabled="busy"
                    @click="rejectOpen = true"
                    >Reject</Button
                >
            </template>
            <Button
                v-if="can.discard"
                type="button"
                variant="outline"
                :class="footerButton"
                class="text-destructive"
                :disabled="busy"
                @click="discardOpen = true"
                >Discard draft</Button
            >
        </footer>

        <Dialog
            v-if="can.upload"
            :open="uploadOpen"
            @update:open="!busy && (uploadOpen = $event)"
        >
            <DialogContent class="confirm-card form-card sm:max-w-[480px]">
                <DialogTitle>Upload a sheet</DialogTitle>
                <ConfirmHero
                    label="Panel medicine list"
                    :value="list.panel"
                    :detail="list.month"
                />
                <form data-testid="upload-sheet" @submit.prevent="sendUpload">
                    <div class="form-panel">
                        <DialogDescription
                            >{{ list.panel }} ·
                            {{ list.month }}</DialogDescription
                        >
                        <p
                            v-for="message in errorMessages"
                            :key="message"
                            class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                            role="alert"
                        >
                            {{ message }}
                        </p>
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>Sheet *</span>
                            <select
                                v-model="upload.sheet"
                                :class="box"
                                required
                            >
                                <option value="">Choose the sheet</option>
                                <option
                                    v-for="s in sheets"
                                    :key="s.key"
                                    :value="s.key"
                                >
                                    {{ s.panel }} · {{ s.title }}
                                </option>
                            </select>
                            <span
                                v-if="chosenColumns.length > 0"
                                class="text-xs font-normal text-muted-foreground"
                                >Columns: {{ chosenColumns.join(', ') }}</span
                            >
                        </label>
                        <a
                            v-if="upload.sheet"
                            :href="`/panel-medicine-lists/templates/${upload.sheet}`"
                            class="inline-block text-[13px] font-semibold text-primary hover:underline"
                            >Download this template (CSV)</a
                        >
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>CSV file *</span>
                            <input
                                type="file"
                                accept=".csv,text/csv"
                                class="w-full text-sm font-normal file:mr-3 file:rounded-full file:border-0 file:bg-muted file:px-4 file:py-2 file:text-sm file:font-semibold"
                                @change="
                                    (e) =>
                                        (upload.file =
                                            (e.target as HTMLInputElement)
                                                .files?.[0] ?? null)
                                "
                            />
                            <span
                                class="text-xs font-normal text-muted-foreground"
                                >Uploading a sheet again replaces it.</span
                            >
                        </label>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="busy"
                            @click="uploadOpen = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="
                                busy ||
                                upload.sheet === '' ||
                                upload.file === null
                            "
                            >{{ busy ? 'Uploading…' : 'Upload' }}</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>

        <OperationalConfirmDialog
            v-model:open="submitOpen"
            title="Send for approval?"
            description="Someone else then approves it."
            :hero="{
                label: 'Medicine list',
                value: list.month,
                detail: list.panel,
            }"
            confirm-label="Send for approval"
            :processing="busy"
            :error="dialogError"
            @confirm="post('submit', {}, () => (submitOpen = false))"
        />
        <OperationalConfirmDialog
            v-model:open="withdrawOpen"
            title="Take back to draft?"
            description="You can change the sheets and send it again."
            :hero="{
                label: 'Medicine list',
                value: list.month,
                detail: list.panel,
            }"
            confirm-label="Take back to draft"
            :processing="busy"
            :error="dialogError"
            @confirm="post('withdraw', {}, () => (withdrawOpen = false))"
        />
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
            :error="errors.effective_from ? '' : dialogError"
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
                <DateField
                    id="pml-effective-from"
                    v-model="effectiveFrom"
                    look="box"
                />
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
            :error="dialogError"
            :processing="busy"
            :confirm-disabled="note.trim().length < 3"
            @confirm="post('reject', { note }, () => (rejectOpen = false))"
        >
            <label class="grid gap-1 text-[13px] font-medium">
                <span>Reason *</span>
                <Textarea
                    v-model="note"
                    maxlength="500"
                    rows="3"
                    class="rounded-[10px]! !border-[1px] border-0 border-[#d2d2d7] text-[15px] dark:border-white/15"
                />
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
            :error="dialogError"
            :processing="busy"
            @confirm="post('discard', {}, () => (discardOpen = false))"
        />
    </main>
</template>
