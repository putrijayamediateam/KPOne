<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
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
    seenMovementId: number;
    seenCheckSequence: number;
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
            ? 'OK'
            : 'Check due';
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
// Page 12 (prototype chips): OK green, Check due red, Never checked amber.
const statusChip = (row: Row) =>
    row.status === 'checked'
        ? 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-green-500/20 dark:text-green-200'
        : row.status === 'no_longer_controlled'
          ? 'bg-muted text-muted-foreground'
          : row.status === 'never'
            ? 'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/20 dark:text-amber-200'
            : 'bg-[#fdecec] text-[#c7141f] dark:bg-red-500/20 dark:text-red-200';

// Owner, 22 Dec 2026 ("fix bagi sama mcm prototype"): Check opens the prototype's pop-up on the list. The count is
// blind (the balance is not shown); the server records it, matching or not, and a difference gets its reason on the
// register page, as before. Someone who may not check this register now is told why, with the register's link.
const checking = ref<Row | null>(null);
const counted = ref('');
const checkKey = ref('');
const checkErrors = ref<Record<string, string>>({});
const checkBusy = ref(false);
const openCheck = (row: Row) => {
    checking.value = row;
    counted.value = '';
    checkKey.value = crypto.randomUUID();
    checkErrors.value = {};
};
const saveCheck = () => {
    const row = checking.value;

    if (!row) {
        return;
    }

    checkErrors.value = {};

    if (counted.value.trim() === '') {
        checkErrors.value = {
            counted: 'Enter the quantity counted on the shelf.',
        };

        return;
    }

    router.post(
        `/inventory/controlled-register/${row.skuPublicId}/checks`,
        {
            expected_branch_id: props.register.expectedBranchId,
            from: 'list',
            idempotency_key: checkKey.value,
            seen_movement_id: row.seenMovementId,
            seen_check_sequence: row.seenCheckSequence,
            counted: counted.value.trim(),
        },
        {
            preserveScroll: true,
            onStart: () => (checkBusy.value = true),
            onFinish: () => (checkBusy.value = false),
            onSuccess: () => (checking.value = null),
            onError: (bag) =>
                (checkErrors.value = bag as Record<string, string>),
        },
    );
};
const checkError = computed(() => Object.values(checkErrors.value)[0] ?? '');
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
                    class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                    data-testid="cd-draft-banner"
                >
                    Draft register — pending pharmacist review. Not a statutory
                    register until a pharmacist approves its format.
                </p>
            </div>
            <div v-if="selected" class="flex flex-wrap gap-2">
                <Link
                    :href="`/inventory/controlled-register/${selected.skuPublicId}`"
                    class="inline-flex h-auto min-h-11 items-center rounded-full bg-[#006ae0] px-3.5 py-[7px] text-[13px] font-semibold text-white hover:bg-[#006ae0]/90 lg:min-h-0"
                    :aria-label="`Open register for ${selected.medicine}`"
                    >Open register</Link
                >
                <!-- The print shows the balance, so it waits until this person has counted (blind count). -->
                <Link
                    v-if="!selected.blind"
                    :href="`/inventory/controlled-register/${selected.skuPublicId}/print`"
                    class="inline-flex h-auto min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3.5 py-[7px] text-[13px] font-semibold text-[#006ae0] hover:bg-primary/10 lg:min-h-0"
                    >Print register</Link
                >
                <span
                    v-else
                    class="inline-flex h-auto min-h-11 cursor-not-allowed items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3.5 py-[7px] text-[13px] font-semibold text-[#006ae0] opacity-50 hover:bg-primary/10 lg:min-h-0"
                    title="The register prints after your own check, because it shows the balance."
                    >Print register</span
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
                <table class="w-full border-collapse text-left text-[13px]">
                    <caption class="sr-only">
                        Controlled medicines
                    </caption>
                    <thead>
                        <tr>
                            <th
                                scope="col"
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                SKU
                            </th>
                            <th
                                scope="col"
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Branch
                            </th>
                            <th
                                scope="col"
                                class="px-1.5 py-[9px] !text-right text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                On hand
                            </th>
                            <th
                                scope="col"
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Movements since last check
                            </th>
                            <th
                                scope="col"
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Last check
                            </th>
                            <th
                                scope="col"
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Status
                            </th>
                            <th
                                scope="col"
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in shown"
                            :key="row.skuPublicId"
                            class="cursor-pointer align-middle hover:bg-muted/40 [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                            :class="
                                selected?.skuPublicId === row.skuPublicId &&
                                shown.length > 1
                                    ? 'bg-[#e8f0fe]/60 dark:bg-blue-500/10'
                                    : ''
                            "
                            @click="selectedSku = row.skuPublicId"
                        >
                            <td class="px-1.5 py-2.5">
                                <button
                                    type="button"
                                    class="text-left text-[13px] font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :aria-pressed="
                                        selected?.skuPublicId ===
                                        row.skuPublicId
                                    "
                                    @click.stop="selectedSku = row.skuPublicId"
                                >
                                    {{ row.skuCode }}
                                </button>
                                <span
                                    class="block text-xs text-[#6e6e73] dark:text-muted-foreground"
                                    >{{ row.medicine }}</span
                                >
                            </td>
                            <td class="px-1.5 py-2.5">{{ row.branch }}</td>
                            <td
                                class="px-1.5 py-2.5 text-right whitespace-nowrap tabular-nums"
                                :class="
                                    row.blind
                                        ? 'text-xs text-[#6e6e73] dark:text-muted-foreground'
                                        : 'font-semibold'
                                "
                            >
                                {{
                                    row.blind
                                        ? 'Shown after your count'
                                        : `${row.balance} ${row.stockUnit}`
                                }}
                            </td>
                            <td class="px-1.5 py-2.5 text-xs tabular-nums">
                                {{ movesWords(row) }}
                            </td>
                            <td class="px-1.5 py-2.5 text-xs">
                                {{ lastCheckWords(row) }}
                            </td>
                            <td class="px-1.5 py-2.5">
                                <div class="flex flex-wrap gap-1">
                                    <span
                                        class="rounded-full px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap"
                                        :class="statusChip(row)"
                                        >{{ statusLabel(row) }}</span
                                    >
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
                                class="px-1.5 py-2.5 text-right whitespace-nowrap"
                            >
                                <button
                                    type="button"
                                    class="inline-flex h-auto min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] hover:bg-primary/10 lg:min-h-0"
                                    :aria-label="`Check ${row.medicine}`"
                                    data-testid="cd-row-check"
                                    @click.stop="openCheck(row)"
                                >
                                    Check
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <Dialog
            :open="checking !== null"
            @update:open="(open) => !open && (checking = null)"
        >
            <DialogContent
                class="confirm-card form-card sm:max-w-[480px]"
                data-testid="cd-check-dialog"
            >
                <DialogTitle>Check {{ checking?.skuCode }}</DialogTitle>
                <ConfirmHero
                    label="Controlled medicine"
                    :value="checking?.medicine"
                    :detail="`${checking?.skuCode} · ${register.branchName}`"
                />
                <DialogDescription class="sr-only"
                    >{{ checking?.medicine }} ·
                    {{ register.branchName }}</DialogDescription
                >
                <div v-if="checking && !checking.blind" class="form-body">
                    <div class="form-panel">
                        <p
                            role="alert"
                            class="rounded-[14px] bg-warning-wash px-3 py-2.5 text-[13px] text-warning-strong"
                        >
                            You cannot check this register now: another person
                            checks after you counted or moved this medicine, and
                            only staff who may check registers can.
                        </p>
                        <ActionLink
                            :href="`/inventory/controlled-register/${checking.skuPublicId}`"
                            variant="outline"
                            class="rounded-full"
                            >Open register</ActionLink
                        >
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="checking = null"
                            >Close</Button
                        >
                    </div>
                </div>
                <form v-else-if="checking" @submit.prevent="saveCheck">
                    <div class="form-panel">
                        <div
                            class="grid gap-2 rounded-[18px] bg-muted/60 px-3.5 py-3"
                        >
                            <p
                                id="cd-count-label"
                                class="text-[13px] text-muted-foreground"
                            >
                                Count the shelf, then type how many
                                {{ checking.stockUnit }}s you see
                            </p>
                            <Input
                                id="cd-count"
                                aria-labelledby="cd-count-label"
                                v-model="counted"
                                inputmode="decimal"
                                maxlength="20"
                                placeholder="0"
                                class="!border-[1px] border-0 border-[#8a8a93] dark:border-white/25"
                            />
                            <InputError :message="checkError" />
                        </div>
                        <p class="text-xs text-muted-foreground">
                            The check does not change stock. A difference is
                            fixed through Stock take.
                        </p>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="secondary"
                            @click="checking = null"
                            >Close</Button
                        >
                        <Button type="submit" :disabled="checkBusy"
                            >Save check</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>
    </main>
</template>
