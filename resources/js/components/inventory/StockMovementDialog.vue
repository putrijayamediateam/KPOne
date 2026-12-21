<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowDownUp, ChevronDown, Download, Lock } from '@lucide/vue';
import { ref, watch } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

/**
 * Owner, 21 Dec 2026 ("dalam prototype dia akan keluar popup kan?"): the prototype's Movement pop-up. One medicine, or one
 * of its batches: a branch dropdown, four tiles (brought forward on the 1st, in, out, balance now), every line newest
 * first with the balance after it, Download CSV and Stock adjustment. Records stays the list of every medicine at once.
 */
export type MovementTarget = { code: string; batch?: string };
type Ledger = {
    code: string;
    batch: string | null;
    title: string;
    sub: string;
    unit: string;
    branch: string;
    monthStart: string;
    tiles: { broughtForward: string; in: string; out: string; now: string };
    rows: Array<{
        id: number;
        date: string;
        place: string;
        what: string;
        batch: string;
        reference: string;
        referenceHref: string | null;
        quantity: string;
        balance: string;
        by: string;
    }>;
    more: boolean;
};

const props = defineProps<{
    target: MovementTarget | null;
    branch: string;
    places: Array<{ value: string; label: string }>;
    locked: boolean;
    canAdjust: boolean;
    canDownload: boolean;
}>();
const emit = defineEmits<{ close: [] }>();

const place = ref(props.branch);
const ledger = ref<Ledger | null>(null);
const failed = ref(false);
const loading = ref(false);

function query(): string {
    const params = new URLSearchParams({
        code: props.target?.code ?? '',
        branch: place.value,
    });

    if (props.target?.batch) {
        params.set('batch', props.target.batch);
    }

    return params.toString();
}

async function load(): Promise<void> {
    if (!props.target) {
        return;
    }

    loading.value = true;
    failed.value = false;

    try {
        const response = await fetch(`/inventory/movement?${query()}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!response.ok) {
            throw new Error('movement request failed');
        }

        ledger.value = (await response.json()) as Ledger;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

watch(
    () => props.target,
    (target) => {
        ledger.value = null;
        place.value = props.branch;

        if (target) {
            void load();
        }
    },
    { immediate: true },
);

function choosePlace(event: Event): void {
    place.value = (event.target as HTMLSelectElement).value;
    void load();
}

const tone = (quantity: string): string =>
    quantity.startsWith('+')
        ? 'text-emerald-700 dark:text-emerald-400'
        : quantity.startsWith('−')
          ? 'text-red-700 dark:text-red-400'
          : 'text-muted-foreground';
</script>

<template>
    <Dialog
        :open="target !== null"
        @update:open="(value: boolean) => !value && emit('close')"
    >
        <DialogContent
            class="flex max-h-[calc(100vh-40px)] w-[min(940px,calc(100vw-24px))] max-w-none flex-col gap-0 overflow-hidden rounded-[22px] p-0 sm:max-w-none"
            data-testid="stock-movement-dialog"
        >
            <div
                class="flex flex-wrap items-start justify-between gap-3 bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] px-5 py-4 pr-14"
            >
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-primary">Movement</p>
                    <DialogTitle class="text-[19px] font-bold">{{
                        ledger?.title ?? target?.code
                    }}</DialogTitle>
                    <DialogDescription class="text-[13px] text-foreground/80">{{
                        ledger?.sub ?? 'Loading…'
                    }}</DialogDescription>
                </div>
                <label class="relative inline-flex">
                    <span class="sr-only">Branch</span>
                    <select
                        :value="place"
                        :disabled="locked"
                        class="h-10 min-w-[170px] cursor-pointer appearance-none rounded-full border border-primary/35 bg-card pr-10 pl-4 text-[14px] font-semibold shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,122,255,0.12)] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-default disabled:border-border disabled:bg-muted disabled:shadow-none"
                        data-testid="movement-branch"
                        @change="choosePlace"
                    >
                        <option
                            v-for="option in places"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </option>
                    </select>
                    <Lock
                        v-if="locked"
                        class="pointer-events-none absolute top-1/2 right-3.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <ChevronDown
                        v-else
                        class="pointer-events-none absolute top-1/2 right-3.5 size-3.5 -translate-y-1/2 text-primary"
                        stroke-width="3"
                        aria-hidden="true"
                    />
                </label>
            </div>

            <div
                v-if="ledger"
                class="grid grid-cols-[repeat(auto-fit,minmax(130px,1fr))] gap-2 px-5 pt-3.5"
                data-testid="movement-tiles"
            >
                <div
                    class="rounded-[14px] bg-black/[0.04] px-3 py-2.5 dark:bg-white/5"
                >
                    <p class="text-lg font-bold tabular-nums">
                        {{ ledger.tiles.broughtForward }} {{ ledger.unit }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Brought forward, {{ ledger.monthStart }}
                    </p>
                </div>
                <div
                    class="rounded-[14px] bg-black/[0.04] px-3 py-2.5 dark:bg-white/5"
                >
                    <p
                        class="text-lg font-bold text-emerald-700 tabular-nums dark:text-emerald-400"
                    >
                        +{{ ledger.tiles.in }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        In since {{ ledger.monthStart
                        }}{{
                            ledger.branch === 'all'
                                ? ' (transfers left out)'
                                : ''
                        }}
                    </p>
                </div>
                <div
                    class="rounded-[14px] bg-black/[0.04] px-3 py-2.5 dark:bg-white/5"
                >
                    <p
                        class="text-lg font-bold text-red-700 tabular-nums dark:text-red-400"
                    >
                        −{{ ledger.tiles.out }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Out since {{ ledger.monthStart }}
                    </p>
                </div>
                <div
                    class="rounded-[14px] bg-black/[0.04] px-3 py-2.5 dark:bg-white/5"
                >
                    <p class="text-lg font-bold text-primary tabular-nums">
                        {{ ledger.tiles.now }} {{ ledger.unit }}
                    </p>
                    <p class="text-xs text-muted-foreground">Balance now</p>
                </div>
            </div>

            <div class="min-h-0 flex-1 overflow-auto px-3 pt-2">
                <p
                    v-if="failed"
                    class="px-2 py-6 text-sm text-red-700 dark:text-red-400"
                    role="alert"
                >
                    Could not load the movement. Close and try again.
                </p>
                <p
                    v-else-if="loading && !ledger"
                    class="px-2 py-6 text-sm text-muted-foreground"
                >
                    Loading…
                </p>
                <table
                    v-else-if="ledger"
                    class="w-full min-w-[760px] border-collapse text-[13px]"
                    data-testid="movement-table"
                >
                    <thead>
                        <tr
                            class="text-left text-xs font-semibold text-muted-foreground"
                        >
                            <th class="px-2 py-2 font-medium">
                                Date &amp; time
                            </th>
                            <th class="px-2 py-2 font-medium">Branch</th>
                            <th class="px-2 py-2 font-medium">Transaction</th>
                            <th class="px-2 py-2 font-medium">Reference</th>
                            <th class="px-2 py-2 text-right font-medium">
                                Qty
                            </th>
                            <th class="px-2 py-2 text-right font-medium">
                                Balance
                            </th>
                            <th class="px-2 py-2 font-medium">By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in ledger.rows"
                            :key="row.id"
                            class="border-t border-border"
                        >
                            <td
                                class="px-2 py-2 whitespace-nowrap text-foreground/80"
                            >
                                {{ row.date }}
                            </td>
                            <td class="px-2 py-2">{{ row.place }}</td>
                            <td class="px-2 py-2">
                                <span class="block">{{ row.what }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ row.batch }}</span
                                >
                            </td>
                            <td class="px-2 py-2">
                                <Link
                                    v-if="row.referenceHref"
                                    :href="row.referenceHref"
                                    class="font-medium text-primary underline underline-offset-2 hover:text-primary/80 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >{{ row.reference }}</Link
                                >
                                <template v-else>{{ row.reference }}</template>
                            </td>
                            <td
                                class="px-2 py-2 text-right font-semibold whitespace-nowrap tabular-nums"
                                :class="tone(row.quantity)"
                            >
                                {{ row.quantity }}
                            </td>
                            <td
                                class="px-2 py-2 text-right font-semibold tabular-nums"
                            >
                                {{ row.balance }}
                            </td>
                            <td class="px-2 py-2">{{ row.by }}</td>
                        </tr>
                        <tr v-if="ledger.rows.length === 0">
                            <td
                                colspan="7"
                                class="px-2 py-6 text-center text-muted-foreground"
                            >
                                No movement here yet.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                class="flex flex-wrap items-center gap-2.5 border-t border-border px-5 py-3"
            >
                <span class="mr-auto text-xs text-muted-foreground"
                    >Newest first. Balance is after each line. Click an invoice
                    number to open the bill.{{
                        ledger?.more ? ' Older lines are in Records.' : ''
                    }}</span
                >
                <a
                    v-if="canDownload && ledger"
                    :href="`/inventory/movement/download?${query()}`"
                    class="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-black/15 px-3.5 text-[13px] font-semibold hover:bg-black/[0.04] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:border-white/20"
                    data-testid="movement-download"
                    ><Download class="size-4" aria-hidden="true" />Download
                    CSV</a
                >
                <Link
                    v-if="canAdjust"
                    href="/inventory/update-stock"
                    class="inline-flex min-h-10 items-center gap-1.5 rounded-full bg-primary px-4 text-[13px] font-semibold text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    data-testid="movement-adjust"
                    ><ArrowDownUp class="size-4" aria-hidden="true" />Stock
                    adjustment</Link
                >
            </div>
        </DialogContent>
    </Dialog>
</template>
