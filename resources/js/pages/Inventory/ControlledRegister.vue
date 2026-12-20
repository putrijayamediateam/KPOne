<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { ActionLink } from '@/components/ui/action-link';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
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
const TILE =
    'inline-flex min-h-11 items-center gap-2 rounded-full px-4 text-[13px] max-sm:justify-between focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9';
const BADGE =
    'rounded-full bg-primary px-1.5 text-xs leading-[18px] font-semibold text-primary-foreground tabular-nums';
const statusLabel = (row: Row) =>
    row.status === 'no_longer_controlled'
        ? 'No longer marked controlled'
        : row.status === 'never'
          ? 'Never checked'
          : row.status === 'checked'
            ? 'Checked'
            : `Not checked since ${row.lastCheckedOn}`;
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
            :description="register.branchName"
        >
        </PageHeader>
        <InventoryHubTabs hub="control" current="recalls" sub="register" />
        <!-- UI parity (owner, 19 Dec 2026): the prototype's "Controlled register" card; each row has its own actions. -->
        <section
            class="grid gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            data-testid="cd-hero"
        >
            <h2 class="text-base font-bold">Controlled register</h2>
            <p
                class="-mt-2 text-xs text-muted-foreground"
                data-testid="hub-page-note"
            >
                {{
                    `Controlled medicines at ${register.branchName}, from the stock records.`
                }}
            </p>
            <div class="flex flex-wrap items-center gap-2">
                <div
                    role="radiogroup"
                    aria-label="Show"
                    class="flex w-fit flex-wrap gap-0.5 rounded-full bg-muted p-[3px] max-sm:w-full max-sm:flex-col max-sm:rounded-[22px]"
                >
                    <SlidingPill />
                    <button
                        type="button"
                        role="radio"
                        :aria-checked="filter === 'all'"
                        :class="[
                            TILE,
                            filter === 'all'
                                ? 'bg-card font-semibold shadow-card'
                                : 'text-foreground',
                        ]"
                        @click="filter = 'all'"
                    >
                        All controlled medicines
                        <span :class="BADGE">{{ register.rows.length }}</span>
                    </button>
                    <button
                        type="button"
                        role="radio"
                        :aria-checked="filter === 'reason'"
                        :class="[
                            TILE,
                            filter === 'reason'
                                ? 'bg-card font-semibold shadow-card'
                                : 'text-foreground',
                        ]"
                        @click="filter = 'reason'"
                    >
                        Difference: reason needed
                        <span :class="BADGE">{{ reasonCount }}</span>
                    </button>
                </div>
                <button
                    type="button"
                    class="ml-auto inline-flex min-h-11 items-center rounded-full px-3 text-[13px] font-medium text-primary hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    :aria-expanded="showAbout"
                    aria-controls="cd-about"
                    @click="showAbout = !showAbout"
                >
                    {{ showAbout ? 'Hide about this page' : 'About this page' }}
                </button>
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
        </section>
        <p
            class="rounded-xl bg-warning-wash p-3 text-sm font-medium text-warning-strong"
            data-testid="cd-draft-banner"
        >
            Draft register — pending pharmacist review. Not a statutory register
            until a pharmacist approves its format.
        </p>
        <div class="grid items-start gap-4">
            <div class="min-w-0">
                <p
                    v-if="!register.rows.length"
                    class="rounded-2xl bg-card p-4 text-sm text-muted-foreground shadow-card dark:ring-1 dark:ring-white/5"
                >
                    No medicine is marked controlled. A medicine appears here
                    once it is marked controlled in the Medicine catalogue and
                    linked to a SKU.
                </p>
                <p
                    v-else-if="!shown.length"
                    class="rounded-2xl bg-card p-4 text-sm text-muted-foreground shadow-card dark:ring-1 dark:ring-white/5"
                    data-testid="cd-none-match"
                >
                    No medicine needs a reason for a difference.
                </p>
                <template v-else>
                    <ul
                        class="space-y-2 lg:hidden"
                        aria-label="Controlled medicines"
                    >
                        <li
                            v-for="row in shown"
                            :key="row.skuPublicId"
                            class="space-y-2 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                        >
                            <div class="min-w-0">
                                <p class="font-medium break-words">
                                    {{ row.medicine }}
                                </p>
                                <p class="text-xs font-medium text-info">
                                    Ubat Terkawal/Controlled Medicine
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    {{ row.skuCode }}
                                </p>
                            </div>
                            <p class="text-sm">
                                On hand:
                                <span class="font-medium tabular-nums">{{
                                    row.blind
                                        ? 'Shown after your count'
                                        : `${row.balance} ${row.stockUnit}`
                                }}</span>
                            </p>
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
                            <ActionLink
                                :href="`/inventory/controlled-register/${row.skuPublicId}`"
                                variant="default"
                                class="min-h-11 w-full rounded-full"
                                :aria-label="`Open register for ${row.medicine}`"
                                >Open register</ActionLink
                            >
                        </li>
                    </ul>
                    <div
                        class="hidden overflow-x-auto rounded-2xl bg-card px-2 shadow-card lg:block dark:ring-1 dark:ring-white/5"
                    >
                        <table class="w-full text-sm">
                            <caption class="sr-only">
                                Controlled medicines
                            </caption>
                            <thead class="text-left text-muted-foreground">
                                <tr>
                                    <th scope="col" class="p-3 font-medium">
                                        Medicine
                                    </th>
                                    <th scope="col" class="p-3 font-medium">
                                        SKU
                                    </th>
                                    <th
                                        scope="col"
                                        class="p-3 text-right font-medium"
                                    >
                                        On hand
                                    </th>
                                    <th scope="col" class="p-3 font-medium">
                                        Check
                                    </th>
                                    <th scope="col" class="p-3">
                                        <span class="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in shown"
                                    :key="row.skuPublicId"
                                    class="cursor-pointer border-t hover:bg-muted/40"
                                    :class="
                                        selected?.skuPublicId ===
                                        row.skuPublicId
                                            ? 'row-chosen'
                                            : ''
                                    "
                                    @click="selectedSku = row.skuPublicId"
                                >
                                    <td class="p-3 font-medium">
                                        <button
                                            type="button"
                                            class="text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            :class="
                                                selected?.skuPublicId ===
                                                row.skuPublicId
                                                    ? 'font-semibold'
                                                    : ''
                                            "
                                            :aria-pressed="
                                                selected?.skuPublicId ===
                                                row.skuPublicId
                                            "
                                            @click.stop="
                                                selectedSku = row.skuPublicId
                                            "
                                        >
                                            {{ row.medicine }}
                                        </button>
                                        <span
                                            class="block text-xs font-medium text-info"
                                            >Ubat Terkawal/Controlled
                                            Medicine</span
                                        >
                                    </td>
                                    <td class="p-3 whitespace-nowrap">
                                        {{ row.skuCode }}
                                    </td>
                                    <td
                                        class="p-3 text-right whitespace-nowrap tabular-nums"
                                    >
                                        {{
                                            row.blind
                                                ? 'Shown after your count'
                                                : `${row.balance} ${row.stockUnit}`
                                        }}
                                    </td>
                                    <td class="p-3">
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
                                            />
                                        </div>
                                    </td>
                                    <td
                                        class="p-3 text-right whitespace-nowrap"
                                    >
                                        <ActionLink
                                            v-if="!row.blind"
                                            :href="`/inventory/controlled-register/${row.skuPublicId}/print`"
                                            variant="outline"
                                            size="sm"
                                            class="mr-1.5 rounded-full"
                                            @click.stop
                                            >Print</ActionLink
                                        >
                                        <ActionLink
                                            :href="`/inventory/controlled-register/${row.skuPublicId}`"
                                            variant="default"
                                            size="sm"
                                            class="rounded-full"
                                            :aria-label="`Open register for ${row.medicine}`"
                                            @click.stop
                                            >Open register</ActionLink
                                        >
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>
        </div>
    </main>
</template>
