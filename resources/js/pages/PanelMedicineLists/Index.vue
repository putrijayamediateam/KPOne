<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { EmptyState } from '@/components/ui/state';

/**
 * PNL-MED-1 (owner, 15 Dec 2026): each Panel's monthly medicine list. A Panel Officer starts a list, uploads the
 * sheets as CSV and sends it; a Finance Officer or the Director approves it. Every check is on the server.
 * Billing and Panel page 9 (owner, 28 Dec 2026): one table; lines to match sit in the list's own row, the sheet templates
 * open as a pop-up, and looking a medicine up is the Medicine lookup tab.
 */
type ListRow = {
    id: string;
    panel: string;
    month: string;
    status: 'draft' | 'waiting' | 'approved' | 'rejected' | 'discarded';
    statusLabel: string;
    inForce: boolean;
    replaced: boolean;
    effectiveFrom: string | null;
    sheets: string[];
    createdBy: string;
    decidedBy: string | null;
};

const props = defineProps<{
    branch: { id: number; name: string };
    can: { propose: boolean; approve: boolean };
    panels: { id: number; name: string }[];
    lists: ListRow[];
    sheets: {
        key: string;
        panel: string;
        title: string;
        columns: string[];
        required: string[];
    }[];
    /** Lists with lines nobody has matched yet (deferred). */
    unmatched?: { id: string; panel: string; month: string; count: number }[];
    /** Drawn behind one list's pop-up. */
    backdrop?: boolean;
}>();

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const otherErrors = computed(() =>
    Object.entries(errors.value)
        .filter(
            ([key, message]) => message && !['panel', 'month'].includes(key),
        )
        .map(([, message]) => message),
);

const starting = ref(false);
const templatesOpen = ref(false);
const toMatch = computed(
    () => new Map((props.unmatched ?? []).map((item) => [item.id, item.count])),
);
const thisMonth = new Date().toISOString().slice(0, 7);
const form = reactive({
    panel: '',
    month: thisMonth,
    busy: false,
    key: crypto.randomUUID(),
});

const start = () => {
    form.busy = true;
    router.post(
        '/panel-medicine-lists',
        {
            expected_branch_id: props.branch.id,
            panel: form.panel === '' ? null : Number(form.panel),
            month: form.month,
            idempotency_key: form.key,
        },
        {
            preserveScroll: true,
            onError: () => (form.key = crypto.randomUUID()),
            onFinish: () => (form.busy = false),
        },
    );
};

const chip = (row: ListRow) =>
    row.inForce || (row.status === 'approved' && !row.replaced)
        ? 'bg-success-wash text-success'
        : row.status === 'waiting'
          ? 'bg-warning-wash text-warning-strong'
          : row.status === 'rejected'
            ? 'bg-destructive/10 text-destructive'
            : 'bg-muted text-muted-foreground';

const byPanel = computed(() => {
    const groups: Record<string, typeof props.sheets> = {};

    for (const sheet of props.sheets) {
        (groups[sheet.panel] ??= []).push(sheet);
    }

    return groups;
});

const card =
    'min-w-0 space-y-3 rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5';
const box =
    'h-11 w-full rounded-[10px] border-0 !border-[1px] border-[#d2d2d7] bg-card px-3 text-[15px] font-normal outline-none focus-visible:border-primary dark:border-white/15';
const cell = 'px-2 py-3 max-md:p-0';
</script>

<template>
    <Head v-if="!backdrop" title="Panel medicine lists" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <header>
            <h1
                class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
            >
                Panel setup
            </h1>
            <p class="mt-0.5 text-[13px] text-muted-foreground">
                {{ branch.name }}
            </p>
        </header>
        <PanelHubTabs hub="setup" current="medicines" />

        <section :class="card">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1 basis-72">
                    <h2 class="text-[16px] font-semibold">
                        Panel medicine lists
                    </h2>
                    <p class="text-[13px] text-muted-foreground">
                        Each Panel's monthly price and quantity limits. Someone
                        else approves each list.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        class="h-10 rounded-full px-4 font-semibold"
                        @click="templatesOpen = true"
                        >Sheet templates</Button
                    >
                    <Button
                        v-if="can.propose"
                        type="button"
                        class="h-10 rounded-full px-5 font-semibold"
                        @click="starting = true"
                        >Start a list</Button
                    >
                </div>
            </div>
            <EmptyState
                v-if="lists.length === 0"
                title="No Panel medicine lists yet"
                description="Start a list for a Panel and month, then upload its sheets."
            />
            <!-- Phones: one block per list, two facts a line, so nothing scrolls sideways. -->
            <table v-else class="w-full table-fixed text-[13.5px] max-md:block">
                <thead
                    class="text-left text-[12.5px] text-muted-foreground max-md:hidden"
                >
                    <tr>
                        <th class="w-[26%] px-2 py-2 font-medium">Panel</th>
                        <th class="w-[10%] px-2 py-2 font-medium">Month</th>
                        <th class="w-[17%] px-2 py-2 font-medium">Status</th>
                        <th class="px-2 py-2 font-medium">Sheets</th>
                        <th class="w-[15%] px-2 py-2 font-medium">
                            Prepared by
                        </th>
                        <th class="w-[15%] px-2 py-2 font-medium">
                            <span class="sr-only">Lines to match</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="max-md:block">
                    <tr
                        v-for="row in lists"
                        :key="row.id"
                        class="relative border-t border-border/60 hover:bg-muted/40 max-md:grid max-md:grid-cols-2 max-md:gap-x-3 max-md:gap-y-2 max-md:py-3"
                        data-testid="medicine-list-row"
                    >
                        <td :class="cell" class="font-semibold">
                            <!-- Whole-row click: the link covers the row. -->
                            <Link
                                :href="`/panel-medicine-lists/${row.id}`"
                                class="wrap-anywhere after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-ring"
                                >{{ row.panel }}</Link
                            >
                        </td>
                        <td :class="cell" class="tabular-nums">
                            {{ row.month }}
                        </td>
                        <td :class="cell">
                            <span
                                class="inline-flex rounded-full px-2.5 py-1 text-[12.5px] font-semibold"
                                :class="chip(row)"
                                :data-testid="
                                    row.inForce ? 'in-force' : undefined
                                "
                                >{{
                                    row.inForce
                                        ? 'In force'
                                        : row.replaced
                                          ? 'Replaced'
                                          : row.statusLabel
                                }}</span
                            >
                            <span
                                v-if="row.effectiveFrom"
                                class="block pt-0.5 text-[12.5px] text-muted-foreground"
                                >From {{ row.effectiveFrom }}</span
                            >
                        </td>
                        <td :class="cell">
                            {{ row.sheets.join(', ') || 'No sheets yet' }}
                        </td>
                        <td :class="cell">
                            <span
                                class="text-xs text-muted-foreground md:hidden"
                                >Prepared by </span
                            >{{ row.createdBy }}
                        </td>
                        <td :class="cell" class="md:text-right">
                            <Link
                                v-if="toMatch.get(row.id)"
                                :href="`/panel-medicine-lists/${row.id}/match`"
                                class="relative z-10 inline-flex h-9 items-center rounded-full border border-input bg-card px-3.5 text-[13px] font-semibold whitespace-nowrap hover:bg-muted/60 max-lg:min-h-11"
                                data-testid="match-lines-link"
                                >{{ can.propose ? 'Match' : 'See' }}
                                {{ toMatch.get(row.id) }}
                                {{
                                    toMatch.get(row.id) === 1 ? 'line' : 'lines'
                                }}</Link
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <Dialog v-if="!backdrop" v-model:open="templatesOpen">
            <DialogContent
                class="max-h-[92dvh] overflow-y-auto rounded-[22px] p-6 sm:max-w-[640px]"
                data-testid="templates"
            >
                <div>
                    <DialogTitle class="text-[20px] font-bold"
                        >Sheet templates</DialogTitle
                    >
                    <DialogDescription class="text-[14px]"
                        >Save each sheet of the Panel's workbook as CSV with
                        these column names.</DialogDescription
                    >
                </div>
                <div v-for="(items, panel) in byPanel" :key="panel">
                    <h3 class="pb-1 text-[13px] font-semibold">{{ panel }}</h3>
                    <div
                        v-for="sheet in items"
                        :key="sheet.key"
                        class="flex items-center gap-3 border-t border-border/60 py-2.5 text-[13.5px]"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ sheet.title }}</p>
                            <p class="text-[12.5px] text-muted-foreground">
                                {{ sheet.columns.join(', ') }}
                            </p>
                        </div>
                        <a
                            :href="`/panel-medicine-lists/templates/${sheet.key}`"
                            :aria-label="`Download the ${panel} ${sheet.title} CSV`"
                            class="inline-flex h-9 shrink-0 items-center rounded-full border border-input bg-card px-3.5 text-[13px] font-semibold hover:bg-muted/60 max-lg:min-h-11"
                            >CSV</a
                        >
                    </div>
                </div>
                <div class="flex justify-end border-t pt-4">
                    <Button
                        type="button"
                        variant="outline"
                        class="h-11 rounded-full px-5 font-semibold"
                        @click="templatesOpen = false"
                        >Close</Button
                    >
                </div>
            </DialogContent>
        </Dialog>

        <Dialog
            v-if="can.propose && !backdrop"
            :open="starting"
            @update:open="!form.busy && (starting = $event)"
        >
            <DialogContent class="confirm-card form-card sm:max-w-[480px]">
                <DialogTitle>Start a list</DialogTitle>
                <ConfirmHero
                    label="Panel medicine list"
                    value="New list"
                    detail="Then upload its sheets"
                />
                <form data-testid="start-list" @submit.prevent="start">
                    <div class="form-panel">
                        <DialogDescription class="sr-only"
                            >Then upload its sheets.</DialogDescription
                        >
                        <p
                            v-for="message in otherErrors"
                            :key="message"
                            class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                            role="alert"
                        >
                            {{ message }}
                        </p>
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>Panel *</span>
                            <select v-model="form.panel" :class="box" required>
                                <option value="">Choose a Panel</option>
                                <option
                                    v-for="p in panels"
                                    :key="p.id"
                                    :value="String(p.id)"
                                >
                                    {{ p.name }}
                                </option>
                            </select>
                            <span
                                v-if="errors.panel"
                                class="text-xs font-normal text-destructive"
                                >{{ errors.panel }}</span
                            >
                        </label>
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>Month of the list *</span>
                            <Input
                                v-model="form.month"
                                type="month"
                                required
                                :class="box"
                            />
                            <span
                                v-if="errors.month"
                                class="text-xs font-normal text-destructive"
                                >{{ errors.month }}</span
                            >
                        </label>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="form.busy"
                            @click="starting = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="form.busy || form.panel === ''"
                            >{{
                                form.busy ? 'Starting…' : 'Start a list'
                            }}</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>
    </main>
</template>
