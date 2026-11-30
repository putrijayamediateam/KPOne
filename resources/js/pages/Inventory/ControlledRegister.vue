<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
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
};

const props = defineProps<{
    register: { expectedBranchId: number; branchName: string; rows: Row[] };
}>();

// Port (demo Controlled register): a pressed row is the selected medicine; the tabs open its register and print page.
const selectedSku = ref<string | null>(null);
const selected = computed(
    () =>
        props.register.rows.find((r) => r.skuPublicId === selectedSku.value) ??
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
const statusTone = (row: Row) =>
    row.status === 'checked'
        ? ('success' as const)
        : row.status === 'no_longer_controlled'
          ? ('neutral' as const)
          : ('warning' as const);
</script>

<template>
    <Head title="Controlled register" />
    <main
        class="mx-auto w-full max-w-[1600px] space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <BackLink href="/inventory" label="Inventory" />
        <PageHeader
            title="Controlled register"
            :description="`Controlled medicines at ${register.branchName}, from the stock records.`"
        />
        <nav
            aria-label="Register views"
            class="flex flex-wrap items-center gap-2"
            data-testid="cd-tabs"
        >
            <span
                class="inline-flex min-h-11 items-center rounded-full bg-card px-4 text-[13px] font-semibold shadow-[inset_0_0_0_1.5px_var(--foreground)] lg:min-h-9"
                aria-current="page"
                >All controlled medicines</span
            >
            <ActionLink
                v-if="selected"
                :href="`/inventory/controlled-register/${selected.skuPublicId}`"
                variant="ghost"
                class="min-h-11 rounded-full lg:min-h-9"
                >One medicine's register</ActionLink
            >
            <span
                v-else
                class="inline-flex min-h-11 items-center px-4 text-[13px] text-muted-foreground lg:min-h-9"
                >One medicine's register (pick a medicine)</span
            >
            <ActionLink
                v-if="selected"
                :href="`/inventory/controlled-register/${selected.skuPublicId}/print`"
                variant="ghost"
                class="min-h-11 rounded-full lg:min-h-9"
                >Register print</ActionLink
            >
            <span
                v-else
                class="inline-flex min-h-11 items-center px-4 text-[13px] text-muted-foreground lg:min-h-9"
                >Register print</span
            >
        </nav>
        <p
            class="rounded-xl border border-warning/25 bg-warning-wash p-3 text-sm font-medium text-warning-strong"
            data-testid="cd-draft-banner"
        >
            Draft register — pending pharmacist review. Not a statutory register
            until a pharmacist approves its format.
        </p>
        <!-- CL3 (demo Controlled register): the medicines in one card, how a check works in a side panel. -->
        <div class="flex flex-wrap items-start gap-4">
            <div class="min-w-0 flex-[999_1_640px]">
                <p
                    v-if="!register.rows.length"
                    class="rounded-xl bg-card p-4 text-sm text-muted-foreground shadow-card"
                >
                    No medicine is marked controlled. A medicine appears here
                    once it is marked controlled in the Medicine catalogue and
                    linked to a SKU.
                </p>

                <template v-else>
                    <ul
                        class="space-y-2 lg:hidden"
                        aria-label="Controlled medicines"
                    >
                        <li
                            v-for="row in register.rows"
                            :key="row.skuPublicId"
                            class="space-y-2 rounded-xl bg-card p-4 shadow-card"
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
                                variant="outline"
                                class="min-h-11 w-full rounded-full border-0 bg-muted"
                                :aria-label="`Open register for ${row.medicine}`"
                                >Open register</ActionLink
                            >
                        </li>
                    </ul>
                    <div
                        class="hidden overflow-x-auto rounded-xl bg-card px-2 shadow-card lg:block"
                    >
                        <table class="w-full text-sm">
                            <caption class="sr-only">
                                Controlled medicines
                            </caption>
                            <thead
                                class="bg-card-quiet text-left text-muted-foreground"
                            >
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
                                    <th scope="col" class="p-3 font-medium">
                                        <span class="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in register.rows"
                                    :key="row.skuPublicId"
                                    class="border-t"
                                    :class="
                                        selectedSku === row.skuPublicId
                                            ? 'bg-muted shadow-[inset_3px_0_0_var(--accent-blue)]'
                                            : ''
                                    "
                                >
                                    <td class="p-3 font-medium">
                                        <button
                                            type="button"
                                            class="text-left hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            :aria-pressed="
                                                selectedSku === row.skuPublicId
                                            "
                                            @click="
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
                                    <td class="p-3 text-right">
                                        <ActionLink
                                            :href="`/inventory/controlled-register/${row.skuPublicId}`"
                                            variant="outline"
                                            class="min-h-9 rounded-full border-0 bg-muted hover:bg-muted/70"
                                            :aria-label="`Open register for ${row.medicine}`"
                                            >Open register</ActionLink
                                        >
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>
            <aside class="w-full min-w-0 flex-[1_1_280px] lg:max-w-[300px]">
                <div class="rounded-xl bg-card px-4 py-[18px] shadow-card">
                    <p class="text-[12.5px] text-muted-foreground">
                        Every movement in or out of this branch is listed with a
                        running balance. A check is signed by a second person:
                        not anyone who recorded a movement since the last check,
                        and not whoever did the last check. A check never
                        changes stock.
                    </p>
                    <p class="mt-3 text-[12.5px] text-muted-foreground">
                        Quantities stay hidden until you record your count, so
                        your check does not depend on the register.
                    </p>
                    <ActionLink
                        href="/inventory/counts"
                        variant="outline"
                        class="mt-3 min-h-11 w-full rounded-full border-0 bg-muted hover:bg-muted/70 lg:min-h-9"
                        >Correct stock with a governed count</ActionLink
                    >
                </div>
                <div
                    class="mt-4 space-y-1 rounded-xl bg-card px-4 py-[18px] shadow-card"
                    data-testid="cd-selected"
                >
                    <h2 class="text-[15px] font-semibold">Selected</h2>
                    <template v-if="selected">
                        <p class="font-medium">{{ selected.medicine }}</p>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{ selected.skuCode }}
                        </p>
                        <p class="text-[12.5px] text-muted-foreground">
                            Press Open register on the row, or use the tabs
                            above.
                        </p>
                    </template>
                    <p v-else class="text-[12.5px] text-muted-foreground">
                        Press a medicine to select it.
                    </p>
                </div>
            </aside>
        </div>
    </main>
</template>
