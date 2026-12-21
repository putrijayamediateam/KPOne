<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';

/**
 * PNL-MED-1 (owner, 15 Dec 2026): each Panel's monthly medicine list. A Panel Officer starts a list, uploads the
 * sheets as CSV and sends it; a Finance Officer or the Director approves it. Every check is on the server.
 */
type ListRow = {
    id: string;
    panel: string;
    month: string;
    status: 'draft' | 'waiting' | 'approved' | 'rejected' | 'discarded';
    statusLabel: string;
    inForce: boolean;
    effectiveFrom: string | null;
    sheets: number;
    createdBy: string;
    decidedBy: string | null;
};

const props = defineProps<{
    branch: { id: number };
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
}>();

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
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

const tone = (status: ListRow['status']) =>
    (
        ({
            draft: 'neutral',
            waiting: 'warning',
            approved: 'success',
            rejected: 'danger',
            discarded: 'neutral',
        }) as const
    )[status];

const byPanel = computed(() => {
    const groups: Record<string, typeof props.sheets> = {};

    for (const sheet of props.sheets) {
        (groups[sheet.panel] ??= []).push(sheet);
    }

    return groups;
});
</script>

<template>
    <Head title="Panel medicine lists" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <header>
            <h1
                class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
            >
                Panel setup
            </h1>
        </header>
        <PanelHubTabs hub="setup" current="medicines" />
        <p class="text-[13px] text-muted-foreground">
            Each Panel's monthly medicine list, with its price and quantity
            limits. A Panel Officer uploads the sheets and someone else approves
            the list. Warnings on Panel visits come in a later step.
        </p>

        <section
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]"
        >
            <div
                class="min-w-0 overflow-hidden rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
            >
                <EmptyState
                    v-if="lists.length === 0"
                    title="No Panel medicine lists yet"
                    description="Start a list for a Panel and month, then upload its sheets."
                />
                <table v-else class="w-full table-fixed text-sm">
                    <thead
                        class="bg-muted/60 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="w-[32%] px-4 py-2 font-medium">Panel</th>
                            <th class="w-[16%] px-3 py-2 font-medium">Month</th>
                            <th class="w-[26%] px-3 py-2 font-medium">
                                Status
                            </th>
                            <th class="w-[10%] px-3 py-2 font-medium">
                                Sheets
                            </th>
                            <th
                                class="hidden w-[16%] px-3 py-2 font-medium sm:table-cell"
                            >
                                Prepared by
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in lists"
                            :key="row.id"
                            class="relative border-t border-border/60 hover:bg-muted/40"
                            data-testid="medicine-list-row"
                        >
                            <td class="truncate px-4 py-2.5 font-medium">
                                <!-- Whole-row click: the link covers the row. -->
                                <Link
                                    :href="`/panel-medicine-lists/${row.id}`"
                                    class="after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-ring"
                                    :title="row.panel"
                                    >{{ row.panel }}</Link
                                >
                            </td>
                            <td class="px-3 py-2.5 tabular-nums">
                                {{ row.month }}
                            </td>
                            <td class="px-3 py-2.5">
                                <StatusBadge
                                    :status="row.status"
                                    :label="row.statusLabel"
                                    :tone="tone(row.status)"
                                />
                                <span
                                    v-if="row.inForce"
                                    class="ml-1 text-xs text-success"
                                    data-testid="in-force"
                                    >In force</span
                                >
                                <span
                                    v-else-if="row.effectiveFrom"
                                    class="ml-1 text-xs text-muted-foreground"
                                    >from {{ row.effectiveFrom }}</span
                                >
                            </td>
                            <td class="px-3 py-2.5 tabular-nums">
                                {{ row.sheets }}
                            </td>
                            <td
                                class="hidden truncate px-3 py-2.5 text-muted-foreground sm:table-cell"
                            >
                                {{ row.createdBy }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <aside class="grid gap-4">
                <form
                    v-if="can.propose"
                    class="grid gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    data-testid="start-list"
                    @submit.prevent="start"
                >
                    <h2 class="text-base font-semibold">Start a list</h2>
                    <div class="grid gap-1 text-[13px] font-medium">
                        <span id="pml-panel-label">Panel *</span>
                        <OperationalSelect
                            :model-value="form.panel"
                            :options="[
                                { value: '', label: 'Choose a Panel' },
                                ...panels.map((p) => ({
                                    value: String(p.id),
                                    label: p.name,
                                })),
                            ]"
                            label="Panel"
                            labelledby="pml-panel-label"
                            trigger-class="h-9 w-full min-w-0"
                            @update:model-value="
                                (value) => (form.panel = String(value))
                            "
                        />
                        <span
                            v-if="errors.panel"
                            class="text-xs font-normal text-destructive"
                            >{{ errors.panel }}</span
                        >
                    </div>
                    <label class="grid gap-1 text-[13px] font-medium">
                        <span>Month of the list *</span>
                        <Input v-model="form.month" type="month" />
                        <span
                            v-if="errors.month"
                            class="text-xs font-normal text-destructive"
                            >{{ errors.month }}</span
                        >
                    </label>
                    <Button
                        type="submit"
                        :disabled="form.busy || form.panel === ''"
                        >{{ form.busy ? 'Starting…' : 'Start list' }}</Button
                    >
                </form>

                <section
                    class="grid gap-2 rounded-2xl bg-card p-4 text-[13px] shadow-card dark:ring-1 dark:ring-white/5"
                    data-testid="templates"
                >
                    <h2 class="text-base font-semibold">Sheet templates</h2>
                    <p class="text-muted-foreground">
                        Save each sheet of the Panel's workbook as CSV with
                        these column names.
                    </p>
                    <div
                        v-for="(items, panel) in byPanel"
                        :key="panel"
                        class="grid gap-1"
                    >
                        <h3 class="text-xs font-semibold text-muted-foreground">
                            {{ panel }}
                        </h3>
                        <a
                            v-for="sheet in items"
                            :key="sheet.key"
                            :href="`/panel-medicine-lists/templates/${sheet.key}`"
                            class="text-primary underline-offset-2 hover:underline"
                            :title="sheet.columns.join(', ')"
                            >{{ sheet.title }} (CSV)</a
                        >
                    </div>
                </section>
            </aside>
        </section>
    </main>
</template>
