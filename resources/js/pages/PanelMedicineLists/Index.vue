<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import PanelMedicineLookupCard from '@/components/panel/PanelMedicineLookupCard.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { EmptyState } from '@/components/ui/state';
import type { MedicineLookup } from '@/types/panel-medicines';

/**
 * PNL-MED-1 (owner, 15 Dec 2026): each Panel's monthly medicine list. A Panel Officer starts a list, uploads the
 * sheets as CSV and sends it; a Finance Officer or the Director approves it. Every check is on the server.
 * Billing and Panel page 9 (owner, 28 Dec 2026): laid out like the prototype.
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
    lookup: MedicineLookup | null;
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

        <div
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_18.5rem]"
        >
            <div class="grid min-w-0 gap-4">
                <PanelMedicineLookupCard
                    v-if="lookup"
                    :lookup="lookup"
                    url="/panel-medicine-lists"
                />

                <section :class="card">
                    <div>
                        <h2 class="text-[16px] font-semibold">
                            Panel medicine lists
                        </h2>
                        <p class="text-[13px] text-muted-foreground">
                            Each Panel's monthly medicine list, with its price
                            and quantity limits. A Panel Officer uploads the
                            sheets and someone else approves the list. The list
                            in force gives the warnings on Panel visits.
                        </p>
                    </div>
                    <Button
                        v-if="can.propose"
                        type="button"
                        class="h-10 rounded-full px-5 font-semibold"
                        @click="starting = true"
                        >Start a list</Button
                    >
                    <EmptyState
                        v-if="lists.length === 0"
                        title="No Panel medicine lists yet"
                        description="Start a list for a Panel and month, then upload its sheets."
                    />
                    <!-- Phones: one block per list, two facts a line, so nothing scrolls sideways. -->
                    <table
                        v-else
                        class="w-full table-fixed text-[13.5px] max-md:block"
                    >
                        <thead
                            class="text-left text-[12.5px] text-muted-foreground max-md:hidden"
                        >
                            <tr>
                                <th class="w-[18%] px-2 py-2 font-medium">
                                    Panel
                                </th>
                                <th class="w-[11%] px-2 py-2 font-medium">
                                    Month
                                </th>
                                <th class="w-[25%] px-2 py-2 font-medium">
                                    Status
                                </th>
                                <th class="px-2 py-2 font-medium">Sheets</th>
                                <th class="w-[14%] px-2 py-2 font-medium">
                                    Prepared by
                                </th>
                                <th class="w-[14%] px-2 py-2 font-medium">
                                    In force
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
                                </td>
                                <td :class="cell">
                                    {{
                                        row.sheets.join(', ') || 'No sheets yet'
                                    }}
                                </td>
                                <td :class="cell">
                                    <span
                                        class="text-xs text-muted-foreground md:hidden"
                                        >Prepared by </span
                                    >{{ row.createdBy }}
                                </td>
                                <td :class="cell" class="tabular-nums">
                                    <span
                                        class="text-xs text-muted-foreground md:hidden"
                                        >In force </span
                                    >{{
                                        row.effectiveFrom
                                            ? `From ${row.effectiveFrom}`
                                            : '—'
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>
            </div>

            <aside class="grid min-w-0 gap-4">
                <section
                    v-if="unmatched && unmatched.length > 0"
                    :class="card"
                    data-testid="unmatched-lists"
                >
                    <div>
                        <h2 class="text-[16px] font-semibold">
                            Panel lines not matched yet
                        </h2>
                        <p class="text-[13px] text-muted-foreground">
                            Lines with no match give no warning. Open a list to
                            match them.
                        </p>
                    </div>
                    <Button
                        v-for="item in unmatched"
                        :key="item.id"
                        variant="outline"
                        as-child
                        class="h-auto min-h-10 w-full rounded-full px-4 py-2 text-center font-semibold whitespace-normal"
                    >
                        <Link :href="`/panel-medicine-lists/${item.id}/match`"
                            >{{ can.propose ? 'Match' : 'See' }}
                            {{ item.count }}
                            {{ item.count === 1 ? 'line' : 'lines' }} ·
                            {{ item.panel }} {{ item.month }}</Link
                        >
                    </Button>
                </section>

                <section :class="card" data-testid="templates">
                    <div>
                        <h2 class="text-[16px] font-semibold">
                            Sheet templates
                        </h2>
                        <p class="text-[13px] text-muted-foreground">
                            Save each sheet of the Panel's workbook as CSV with
                            these column names.
                        </p>
                    </div>
                    <div v-for="(items, panel) in byPanel" :key="panel">
                        <h3
                            class="pb-1 text-[12.5px] font-semibold text-muted-foreground"
                        >
                            {{ panel }}
                        </h3>
                        <div
                            v-for="sheet in items"
                            :key="sheet.key"
                            class="border-t border-border/60 py-2 text-[13px]"
                        >
                            <a
                                :href="`/panel-medicine-lists/templates/${sheet.key}`"
                                class="font-medium text-primary underline-offset-2 hover:underline"
                                >{{ sheet.title }} (CSV)</a
                            >
                            <p class="text-[12.5px] text-muted-foreground">
                                {{ sheet.columns.join(', ') }}
                            </p>
                        </div>
                    </div>
                </section>
            </aside>
        </div>

        <Dialog
            v-if="can.propose && !backdrop"
            :open="starting"
            @update:open="!form.busy && (starting = $event)"
        >
            <DialogContent class="rounded-[22px] p-6 sm:max-w-[520px]">
                <form
                    class="space-y-4"
                    data-testid="start-list"
                    @submit.prevent="start"
                >
                    <div>
                        <DialogTitle class="text-[20px] font-bold"
                            >Start a list</DialogTitle
                        >
                        <DialogDescription class="text-[14px]"
                            >Then upload its sheets.</DialogDescription
                        >
                    </div>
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
                    <div class="flex justify-end gap-2 border-t pt-4">
                        <Button
                            type="button"
                            variant="outline"
                            class="h-11 rounded-full px-5 font-semibold"
                            :disabled="form.busy"
                            @click="starting = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="h-11 rounded-full px-6 font-semibold"
                            :disabled="form.busy || form.panel === ''"
                            >{{
                                form.busy ? 'Starting…' : 'Start a list'
                            }}</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </main>
</template>
