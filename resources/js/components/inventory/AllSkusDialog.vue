<script setup lang="ts">
// Owner pick B (28 Dec 2026): All SKUs opens every SKU over Product & service. `code` opens one SKU's edit form straight
// away (Edit SKU on the medicine card), without the list behind it.
import { computed, ref, watch } from 'vue';
import BarcodeLabelDialog from '@/components/inventory/BarcodeLabelDialog.vue';
import SkuEditDialog from '@/components/inventory/SkuEditDialog.vue';
import SkuListTable from '@/components/inventory/SkuListTable.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { requestJson } from '@/lib/json-client';
import type { SkuListData, SkuStatus } from '@/lib/sku-list';

const props = defineProps<{ open: boolean; code?: string | null }>();
const emit = defineEmits<{ 'update:open': [open: boolean] }>();

type Query = { q: string; status: SkuStatus; page: number };
const first = (): Query => ({
    q: props.code ?? '',
    status: props.code ? 'all' : 'active',
    page: 1,
});
const query = ref<Query>(first());
const skus = ref<SkuListData | null>(null);
const busy = ref(false);
const failed = ref(false);
const editing = ref<string | null>(null);
const labelFor = ref<{ skuCode: string; name: string } | null>(null);
const editingSku = computed(
    () => rowsNow().find((sku) => sku.publicId === editing.value) ?? null,
);
const rowsNow = () => skus.value?.rows ?? [];
let latest = 0;
const load = async (next: Query = query.value) => {
    const request = ++latest;
    query.value = next;
    busy.value = true;
    failed.value = false;

    try {
        const data = await requestJson<SkuListData>(
            `/inventory/skus?${new URLSearchParams({ ...(next.q ? { q: next.q } : {}), status: next.status, page: String(next.page) })}`,
        );

        // A slower, older answer never replaces a newer one.
        if (request === latest) {
            skus.value = data;
        }
    } catch {
        failed.value = request === latest;
    } finally {
        if (request === latest) {
            busy.value = false;
        }
    }
};
watch(
    () => props.open,
    async (open) => {
        editing.value = null;

        if (!open) {
            return;
        }

        skus.value = null;
        await load(first());

        if (props.code) {
            editing.value =
                rowsNow().find((sku) => sku.skuCode === props.code)?.publicId ??
                null;
        }
    },
);
const closeEdit = () => {
    editing.value = null;

    if (props.code) {
        emit('update:open', false);
    }
};
// One SKU asked for and found: only its form shows.
const listOpen = computed(
    () => props.open && !(props.code && (busy.value || editingSku.value)),
);
</script>

<template>
    <Dialog
        :open="listOpen"
        @update:open="(value: boolean) => !value && emit('update:open', false)"
    >
        <DialogContent
            class="flex max-h-[92vh] flex-col gap-3 overflow-y-auto rounded-[22px] sm:max-w-[1120px]"
            data-testid="all-skus-dialog"
        >
            <DialogHeader>
                <DialogTitle class="text-[17px]">All SKUs</DialogTitle>
                <DialogDescription
                    >Name, barcode and storage of every stock
                    item.</DialogDescription
                >
            </DialogHeader>
            <div
                v-if="failed"
                role="alert"
                class="flex flex-wrap items-center gap-3 text-[13px] text-destructive"
            >
                The list could not load.
                <Button
                    type="button"
                    variant="outline"
                    class="h-11 rounded-full lg:h-9"
                    @click="load()"
                    >Try again</Button
                >
            </div>
            <SkuListTable
                v-if="skus"
                :skus="skus"
                :busy="busy"
                @visit="load"
                @edit="(sku) => (editing = sku.publicId)"
                @label="
                    (sku) =>
                        (labelFor = {
                            skuCode: sku.skuCode,
                            name: sku.item.genericName,
                        })
                "
            />
            <p
                v-else-if="busy"
                class="py-6 text-[13px] text-muted-foreground"
                aria-live="polite"
            >
                Loading…
            </p>
        </DialogContent>
    </Dialog>
    <SkuEditDialog
        :sku="editingSku"
        from="product"
        @close="closeEdit"
        @saved="load()"
        @label="
            (sku) =>
                (labelFor = {
                    skuCode: sku.skuCode,
                    name: sku.item.genericName,
                })
        "
    />
    <BarcodeLabelDialog :sku="labelFor" @close="labelFor = null" />
</template>
