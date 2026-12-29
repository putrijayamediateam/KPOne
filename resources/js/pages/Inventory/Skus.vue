<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BarcodeLabelDialog from '@/components/inventory/BarcodeLabelDialog.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import SkuEditDialog from '@/components/inventory/SkuEditDialog.vue';
import SkuListTable from '@/components/inventory/SkuListTable.vue';
import { PageHeader } from '@/components/ui/page-header';
import type { SkuListData } from '@/lib/sku-list';

const props = defineProps<{ skus: SkuListData }>();

const editing = ref<string | null>(null);
// Read from the rows, so a pack change shows its new state in the open pop-up.
const editingSku = computed(
    () => props.skus.rows.find((sku) => sku.publicId === editing.value) ?? null,
);
// Slice 5 (owner, 18 Dec 2026): a printable Code 128 label of the SKU code, for every stock holder.
const labelFor = ref<{ skuCode: string; name: string } | null>(null);
</script>

<template>
    <Head title="SKUs" />
    <main
        class="flex w-full flex-col gap-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6"
    >
        <PageHeader
            class="text-base"
            title="Product & service"
            :description="skus.branchName"
        />
        <InventoryHubTabs hub="stock" current="skus" />
        <section
            class="rounded-[18px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
            aria-label="All SKUs"
        >
            <h2 class="mb-3 text-base font-bold">All SKUs</h2>
            <SkuListTable
                :skus="skus"
                @visit="
                    (query) =>
                        router.get(
                            '/inventory/skus',
                            { ...query, q: query.q || undefined },
                            { preserveScroll: true, preserveState: true },
                        )
                "
                @edit="(sku) => (editing = sku.publicId)"
                @label="
                    (sku) =>
                        (labelFor = {
                            skuCode: sku.skuCode,
                            name: sku.item.genericName,
                        })
                "
            />
        </section>
        <SkuEditDialog
            :sku="editingSku"
            :filters="skus.filters"
            @close="editing = null"
            @label="
                (sku) =>
                    (labelFor = {
                        skuCode: sku.skuCode,
                        name: sku.item.genericName,
                    })
            "
        />
        <BarcodeLabelDialog :sku="labelFor" @close="labelFor = null" />
    </main>
</template>
