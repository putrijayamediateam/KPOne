<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { ActionLink } from '@/components/ui/action-link';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';

// STK-24: the controlled-drug register, read from the stock ledger. DRAFT pending pharmacist review.
type Row = {
    skuPublicId: string;
    medicine: string;
    skuCode: string;
    stockUnit: string;
    balance: string | null;
    blind: boolean;
    status: 'checked' | 'moved_since' | 'never' | 'no_longer_controlled';
    lastCheckedOn: string | null;
    lastOutcome: 'matches' | 'differs' | null;
    /** STK-40b: the last check differs and its reason has not been added yet. */
    reasonNeeded: boolean;
    branch: string;
    movesSince: number;
    inSince: string | null;
    outSince: string | null;
    lastCheckedBy: string | null;
};

const props = defineProps<{
    register: { expectedBranchId: number; branchName: string; rows: Row[] };
}>();

// Page review 57 (owner, 9 Dec 2026, layout B): a pressed row is the chosen medicine (the first one until then); the
// panel beside the list opens its register and print page. The tiles only narrow the list on screen.
const filter = ref<'all' | 'reason'>('all');
const showAbout = ref(false);
const reasonCount = computed(
    () => props.register.rows.filter((r) => r.reasonNeeded).length,
);
const shown = computed(() =>
    filter.value === 'reason'
        ? props.register.rows.filter((r) => r.reasonNeeded)
        : props.register.rows,
);
const selectedSku = ref<string | null>(null);
const selected = computed(
    () =>
        props.register.rows.find((r) => r.skuPublicId === selectedSku.value) ??
        shown.value[0] ??
        null,
);
const statusLabel = (row: Row) =>
    row.status === 'no_longer_controlled'
        ? 'No longer marked controlled'
        : row.status === 'never'
          ? 'Never checked'
          : row.status === 'checked'
            ? 'Checked'
            : `Not checked since ${row.lastCheckedOn}`;
const trim = (value: string | null) =>
    value === null ? '' : String(Number(value));
const movesWords = (row: Row) =>
    row.movesSince === 0
        ? 'None'
        : row.inSince === null
          ? String(row.movesSince)
          : `${row.movesSince} (in ${trim(row.inSince)}, out ${trim(row.outSince)})`;
const lastCheckWords = (row: Row) =>
    row.lastCheckedOn === null
        ? 'Never'
        : [
              row.lastCheckedOn,
              row.lastCheckedBy,
              row.lastOutcome === 'matches'
                  ? 'matched'
                  : row.lastOutcome === 'differs'
                    ? 'differed'
                    : null,
          ]
              .filter(Boolean)
              .join(' · ');
const statusTone = (row: Row) =>
    row.status === 'checked'
        ? ('success' as const)
        : row.status === 'no_longer_controlled'
          ? ('neutral' as const)
          : ('warning' as const);
</script>

<template>
    <Head title="Controlled register" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader
            class="text-base"
            title="Inventory"
            hide-branch
            :description="register.branchName"
        >
        </PageHeader>
        <InventoryHubTabs hub="control" current="recalls" sub="register" />
        <!-- UI parity (owner, 20 Dec 2026): the prototype's two cards, "Register per medicine and print" and
             "Controlled register" with Branch, Movements since last check, Last check, Status and Check. -->
        <section
            class="flex flex-wrap items-start justify-between gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            data-testid="cd-print-card"
        >
            <div class="min-w-0 flex-1">
                <h2 class="text-base font-bold">
                    Register per medicine and print
                </h2>
                <p class="text-xs text-muted-foreground">
                    Each controlled medicine has its own register page:
                    movements, balance and earlier checks.
                </p>
                <p
                    class="mt-1 text-xs font-medium text-warning-strong"
                    data-testid="cd-draft-banner"
                >
                    Draft register — pending pharmacist review. Not a statutory
                    register until a pharmacist approves its format.
                </p>
            </div>
            <div v-if="selected" class="flex flex-wrap gap-2">
                <ActionLink
                    :href="`/inventory/controlled-register/${selected.skuPublicId}`"
                    variant="default"
                    class="rounded-full"
                    :aria-label="`Open register for ${selected.medicine}`"
                    >Open register</ActionLink
                >
                <ActionLink
                    v-if="!selected.blind"
                    :href="`/inventory/controlled-register/${selected.skuPublicId}/print`"
                    variant="outline"
                    class="rounded-full border-primary/40 text-primary"
                    >Print register</ActionLink
                >
            </div>
        </section>
        <section
            class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            data-testid="cd-hero"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-bold">Controlled register</h2>
                    <p
                        class="text-xs text-muted-foreground"
                        data-testid="hub-page-note"
                    >
                        Every medicine marked controlled appears here by itself.
                        The balance comes from the stock movements, nobody types
                        it. A second person checks the shelf.
                        {{ `Controlled medicines at ${register.branchName}.` }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <label for="cd-filter" class="sr-only">Show</label>
                    <select
                        id="cd-filter"
                        v-model="filter"
                        class="h-9 rounded-full border bg-card px-3 text-[13px]"
                    >
                        <option value="all">
                            All controlled medicines ({{
                                register.rows.length
                            }})
                        </option>
                        <option value="reason">
                            Difference: reason needed ({{ reasonCount }})
                        </option>
                    </select>
                    <button
                        type="button"
                        class="inline-flex min-h-9 items-center rounded-full px-3 text-[13px] font-medium text-primary hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :aria-expanded="showAbout"
                        aria-controls="cd-about"
                        @click="showAbout = !showAbout"
                    >
                        {{
                            showAbout
                                ? 'Hide about this page'
                                : 'About this page'
                        }}
                    </button>
                </div>
            </div>
            <div
                v-show="showAbout"
                id="cd-about"
                class="grid gap-3 rounded-xl bg-muted/50 p-4"
            >
                <p class="text-[12.5px] text-muted-foreground">
                    Every movement in or out of this branch is listed with a
                    running balance. A check is signed by a second person: not
                    anyone who recorded a movement since the last check, and not
                    whoever did the last check. A check never changes stock.
                </p>
                <p class="text-[12.5px] text-muted-foreground">
                    Quantities stay hidden until you record your count, so your
                    check does not depend on the register.
                </p>
                <ActionLink
                    href="/inventory/counts"
                    variant="outline"
                    class="min-h-11 w-fit rounded-full border-0 bg-card hover:bg-card/70 lg:min-h-9"
                    >Correct stock with a governed count</ActionLink
                >
            </div>
            <p
                v-if="!register.rows.length"
                class="text-sm text-muted-foreground"
            >
                No medicine is marked controlled. A medicine appears here once
                it is marked controlled in the Medicine catalogue and linked to
                a SKU.
            </p>
            <p
                v-else-if="!shown.length"
                class="text-sm text-muted-foreground"
                data-testid="cd-none-match"
            >
                No medicine needs a reason for a difference.
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <caption class="sr-only">
                        Controlled medicines
                    </caption>
                    <thead class="text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th scope="col" class="px-2 py-2 font-medium">
                                SKU
                            </th>
                            <th scope="col" class="px-2 py-2 font-medium">
                                Branch
                            </th>
                            <th
                                scope="col"
                                class="px-2 py-2 text-right font-medium"
                            >
                                On hand
                            </th>
                            <th scope="col" class="px-2 py-2 font-medium">
                                Movements since last check
                            </th>
                            <th scope="col" class="px-2 py-2 font-medium">
                                Last check
                            </th>
                            <th scope="col" class="px-2 py-2 font-medium">
                                Status
                            </th>
                            <th scope="col" class="px-2 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in shown"
                            :key="row.skuPublicId"
                            class="cursor-pointer border-b align-top last:border-b-0 hover:bg-muted/40"
                            :class="
                                selected?.skuPublicId === row.skuPublicId
                                    ? 'row-chosen'
                                    : ''
                            "
                            @click="selectedSku = row.skuPublicId"
                        >
                            <td class="px-2 py-2.5">
                                <button
                                    type="button"
                                    class="text-left font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :aria-pressed="
                                        selected?.skuPublicId ===
                                        row.skuPublicId
                                    "
                                    @click.stop="selectedSku = row.skuPublicId"
                                >
                                    {{ row.skuCode }}
                                </button>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ row.medicine }}</span
                                >
                                <span
                                    class="block text-xs font-medium text-info"
                                    >Ubat Terkawal/Controlled Medicine</span
                                >
                            </td>
                            <td class="px-2 py-2.5">{{ row.branch }}</td>
                            <td
                                class="px-2 py-2.5 text-right font-semibold whitespace-nowrap tabular-nums"
                            >
                                {{
                                    row.blind
                                        ? 'Shown after your count'
                                        : `${row.balance} ${row.stockUnit}`
                                }}
                            </td>
                            <td class="px-2 py-2.5 tabular-nums">
                                {{ movesWords(row) }}
                            </td>
                            <td class="px-2 py-2.5">
                                {{ lastCheckWords(row) }}
                            </td>
                            <td class="px-2 py-2.5">
                                <div class="flex flex-wrap gap-1">
                                    <StatusBadge
                                        :status="row.status"
                                        :label="statusLabel(row)"
                                        :tone="statusTone(row)"
                                    />
                                    <StatusBadge
                                        v-if="row.reasonNeeded"
                                        status="reason-needed"
                                        label="Difference: reason needed"
                                        tone="warning"
                                        data-testid="cd-row-reason-needed"
                                    />
                                </div>
                            </td>
                            <td
                                class="px-2 py-2.5 text-right whitespace-nowrap"
                            >
                                <ActionLink
                                    :href="`/inventory/controlled-register/${row.skuPublicId}`"
                                    variant="outline"
                                    size="sm"
                                    class="rounded-full border-primary/40 text-primary"
                                    :aria-label="`Check ${row.medicine}`"
                                    @click.stop
                                    >Check</ActionLink
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</template>
