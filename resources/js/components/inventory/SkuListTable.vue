<script setup lang="ts">
// Owner pick B (28 Dec 2026): one SKU table for the All SKUs pop-up and the SKUs page: search, four pills with counts, one
// Edit SKU button a row. The caller fetches (a page visit or JSON), this only asks for it.
import { Link } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { ref, watch } from 'vue';
import { CompactPagination } from '@/components/ui/pagination';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { openRow } from '@/composables/useRowLink';
import { handlingOf, storageText } from '@/lib/sku-list';
import type { Sku, SkuListData, SkuStatus } from '@/lib/sku-list';

const props = defineProps<{ skus: SkuListData; busy?: boolean }>();
const emit = defineEmits<{
    visit: [query: { q: string; status: SkuStatus; page: number }];
    edit: [sku: Sku];
    label: [sku: Sku];
}>();
const q = ref(props.skus.filters.q);
watch(
    () => props.skus.filters.q,
    (value) => (q.value = value),
);
const pills: { key: SkuStatus; label: string }[] = [
    { key: 'active', label: 'Active' },
    { key: 'inactive', label: 'Inactive' },
    { key: 'all', label: 'All' },
    { key: 'no_barcode', label: 'No barcode' },
];
const visit = (status: SkuStatus = props.skus.filters.status, page = 1) =>
    emit('visit', { q: q.value.trim(), status, page });
// A click anywhere on a row edits it (page review 53); the button stays for keyboard users.
const openEdit = (event: MouseEvent, sku: Sku) => {
    if (props.skus.canManage) {
        openRow(event, () => emit('edit', sku));
    }
};
const small =
    'inline-flex min-h-11 items-center rounded-full border border-primary/35 bg-card px-3 text-xs font-semibold whitespace-nowrap text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8';
</script>

<template>
    <div class="flex min-w-0 flex-col gap-3" :aria-busy="busy">
        <div class="flex flex-wrap items-center gap-2.5">
            <form
                class="relative w-full max-w-[320px]"
                role="search"
                @submit.prevent="visit()"
            >
                <label for="sku-search" class="sr-only"
                    >Search SKU code, name or barcode</label
                >
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    id="sku-search"
                    v-model="q"
                    type="search"
                    maxlength="100"
                    placeholder="Search SKU code, name or barcode"
                    class="h-11 w-full rounded-[10px] !border-[1px] border-0 border-black/15 bg-card pr-3 pl-9 text-[13px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:h-10 dark:border-white/15"
                    @search="visit()"
                />
            </form>
            <div
                class="relative flex flex-wrap gap-0.5 rounded-[25px] bg-muted p-[3px]"
                role="group"
                aria-label="Show"
                data-testid="sku-status-tabs"
            >
                <SlidingPill />
                <button
                    v-for="pill in pills"
                    :key="pill.key"
                    type="button"
                    :aria-pressed="skus.filters.status === pill.key"
                    class="inline-flex min-h-11 items-center rounded-full px-3.5 text-[13px] font-semibold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                    :class="
                        skus.filters.status === pill.key
                            ? 'bg-card text-foreground shadow-card'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="visit(pill.key)"
                >
                    {{ pill.label
                    }}<span
                        class="ml-1.5 rounded-full px-1.5 py-px text-xs font-medium tabular-nums"
                        :class="
                            skus.filters.status === pill.key
                                ? 'bg-primary text-primary-foreground'
                                : 'bg-black/[0.06] dark:bg-white/10'
                        "
                        >{{ skus.counts[pill.key] }}</span
                    >
                </button>
            </div>
            <p
                v-if="skus.filters.q"
                class="text-xs text-muted-foreground"
                aria-live="polite"
            >
                {{ skus.total }} {{ skus.total === 1 ? 'SKU' : 'SKUs' }}
            </p>
        </div>
        <p
            v-if="!skus.canManage"
            class="text-[13px] text-muted-foreground"
            data-testid="view-only-note"
        >
            You can view SKUs but not change them.
        </p>
        <p
            v-if="skus.rows.length === 0"
            class="py-6 text-[13px] text-muted-foreground"
        >
            No SKUs match. Try another name, code or barcode.
        </p>
        <table v-else class="w-full text-[13px] max-lg:block" aria-label="SKUs">
            <thead class="max-lg:sr-only">
                <tr class="text-left text-muted-foreground">
                    <th class="px-2 py-2 font-medium">Product</th>
                    <th class="px-2 py-2 font-medium">Unit</th>
                    <th class="px-2 py-2 font-medium">Storage</th>
                    <th class="px-2 py-2 font-medium">Handling</th>
                    <th class="px-2 py-2 font-medium">Barcode</th>
                    <th class="px-2 py-2 font-medium">Status</th>
                    <th class="px-2 py-2">
                        <span class="sr-only">Actions</span>
                    </th>
                </tr>
            </thead>
            <tbody class="max-lg:block">
                <tr
                    v-for="sku in skus.rows"
                    :key="sku.publicId"
                    class="border-t border-border align-middle max-lg:flex max-lg:flex-wrap max-lg:items-center max-lg:gap-x-3 max-lg:gap-y-1 max-lg:py-3 lg:[&>td]:px-2 lg:[&>td]:py-2"
                    :class="
                        skus.canManage
                            ? 'cursor-pointer hover:bg-black/[0.035] dark:hover:bg-white/5'
                            : ''
                    "
                    :data-testid="`sku-row-${sku.publicId}`"
                    @click="openEdit($event, sku)"
                >
                    <td class="min-w-0 max-lg:w-full">
                        <span class="block font-semibold">{{
                            sku.item.brandName || sku.item.genericName
                        }}</span>
                        <span class="block text-xs text-muted-foreground"
                            >{{ sku.skuCode
                            }}<template
                                v-if="
                                    sku.item.brandName &&
                                    sku.item.brandName !== sku.item.genericName
                                "
                            >
                                · {{ sku.item.genericName }}</template
                            ></span
                        >
                    </td>
                    <td>
                        {{ sku.stockUnit
                        }}<span
                            v-if="sku.dispensingUnit !== sku.stockUnit"
                            class="block text-xs text-muted-foreground"
                            >dispensed in {{ sku.dispensingUnit }}</span
                        >
                    </td>
                    <td>{{ storageText(sku) }}</td>
                    <td>
                        <span
                            v-if="handlingOf(sku).length === 0"
                            class="text-muted-foreground max-lg:hidden"
                            >—</span
                        >
                        <span
                            v-for="word in handlingOf(sku)"
                            :key="word"
                            class="mr-1 inline-block rounded-full px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap"
                            :class="
                                word === 'Protect from light'
                                    ? 'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-200'
                                    : 'bg-primary/10 text-primary'
                            "
                            >{{ word }}</span
                        >
                    </td>
                    <td>
                        <span v-if="sku.barcode" class="tabular-nums">{{
                            sku.barcode
                        }}</span>
                        <span
                            v-else
                            class="rounded-full bg-[#fff4dc] px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-200"
                            >No barcode</span
                        >
                        <span
                            v-if="sku.barcodeShared"
                            class="mt-1 block w-fit text-xs text-warning-strong"
                            >Barcode also on another SKU. Fix it on
                            <Link
                                href="/inventory/readiness"
                                class="text-link underline"
                                >Stock readiness</Link
                            >.</span
                        >
                    </td>
                    <td>
                        <span
                            class="rounded-full px-[9px] py-0.5 text-xs font-semibold"
                            :class="
                                sku.active
                                    ? 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/15 dark:text-emerald-200'
                                    : 'bg-muted text-muted-foreground'
                            "
                            >{{ sku.active ? 'Active' : 'Inactive' }}</span
                        >
                    </td>
                    <td class="text-right max-lg:ml-auto">
                        <button
                            v-if="skus.canManage"
                            type="button"
                            :class="small"
                            :aria-label="`Edit ${sku.skuCode}`"
                            @click="emit('edit', sku)"
                        >
                            Edit SKU
                        </button>
                        <button
                            v-else
                            type="button"
                            :class="small"
                            :aria-label="`Barcode label for ${sku.skuCode}`"
                            data-testid="sku-barcode-label"
                            @click="emit('label', sku)"
                        >
                            Barcode label
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
        <CompactPagination
            v-if="skus.lastPage > 1"
            :current-page="skus.page"
            :last-page="skus.lastPage"
            :total="skus.total"
            @change="(page) => visit(skus.filters.status, page)"
        />
    </div>
</template>
