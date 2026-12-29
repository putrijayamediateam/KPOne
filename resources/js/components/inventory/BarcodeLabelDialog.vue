<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { code128Bars, code128Encodable } from '@/lib/code128';

/**
 * Inventory build, slice 5 (owner, 18 Dec 2026: "kita boleh generate barcode tak?" ... "ni mmg mantap"; label size
 * about 38 × 25 mm, "guna la jenis barcode sesuai kita"): a printable Code 128 sticker of the SKU code, for boxes,
 * strips or shelves with no factory barcode. Scanning it finds the SKU by its code (InventoryCodeLookupService). Printing
 * happens in the browser only; nothing is saved.
 */
const props = defineProps<{
    sku: { skuCode: string; name: string } | null;
}>();
const emit = defineEmits<{ close: [] }>();

const LABEL_WIDTH_MM = 38;
const LABEL_HEIGHT_MM = 25;
const MAX_COPIES = 200;

const copies = ref('1');
watch(
    () => props.sku,
    () => {
        copies.value = '1';
    },
);

const count = computed(() => Number(copies.value));
const error = computed(() =>
    !Number.isInteger(count.value) ||
    count.value < 1 ||
    count.value > MAX_COPIES
        ? `Enter a whole number from 1 to ${MAX_COPIES}.`
        : props.sku && !code128Encodable(props.sku.skuCode)
          ? 'This SKU code has characters a barcode cannot carry.'
          : '',
);
const barcode = computed(() =>
    props.sku && code128Encodable(props.sku.skuCode)
        ? code128Bars(props.sku.skuCode)
        : null,
);

const SVG = 'http://www.w3.org/2000/svg';

/** One sticker, built with DOM calls so no SKU text is ever read as markup. */
const sticker = (doc: Document): HTMLElement => {
    const label = doc.createElement('div');
    label.className = 'label';
    const name = doc.createElement('div');
    name.className = 'name';
    name.textContent = props.sku?.name ?? '';
    const svg = doc.createElementNS(SVG, 'svg');
    svg.setAttribute('viewBox', `0 0 ${barcode.value?.width ?? 0} 40`);
    svg.setAttribute('preserveAspectRatio', 'none');

    for (const bar of barcode.value?.bars ?? []) {
        const rect = doc.createElementNS(SVG, 'rect');
        rect.setAttribute('x', String(bar.x));
        rect.setAttribute('y', '0');
        rect.setAttribute('width', String(bar.w));
        rect.setAttribute('height', '40');
        svg.appendChild(rect);
    }

    const code = doc.createElement('div');
    code.className = 'code';
    code.textContent = props.sku?.skuCode ?? '';
    label.append(name, svg, code);

    return label;
};

const print = (): void => {
    if (error.value || !barcode.value) {
        return;
    }

    const frame = document.createElement('iframe');
    frame.setAttribute('aria-hidden', 'true');
    frame.style.cssText =
        'position:fixed;width:0;height:0;border:0;visibility:hidden';
    document.body.appendChild(frame);
    const doc = frame.contentDocument;

    if (!doc || !frame.contentWindow) {
        frame.remove();

        return;
    }

    const style = doc.createElement('style');
    style.textContent = `@page { size: ${LABEL_WIDTH_MM}mm ${LABEL_HEIGHT_MM}mm; margin: 0; }
        body { margin: 0; font-family: Arial, sans-serif; }
        .label { width: ${LABEL_WIDTH_MM}mm; height: ${LABEL_HEIGHT_MM}mm; box-sizing: border-box; padding: 1.5mm 2mm;
            display: flex; flex-direction: column; justify-content: space-between; page-break-after: always; overflow: hidden; }
        .name { font-size: 6.5pt; font-weight: bold; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        svg { width: 100%; height: 12mm; }
        .code { font-size: 7pt; text-align: center; letter-spacing: 0.3pt; }`;
    doc.head.appendChild(style);

    for (let i = 0; i < count.value; i++) {
        doc.body.appendChild(sticker(doc));
    }

    frame.contentWindow.addEventListener('afterprint', () => frame.remove());
    frame.contentWindow.focus();
    frame.contentWindow.print();
    emit('close');
};
</script>

<template>
    <Dialog
        :open="sku !== null"
        @update:open="(open: boolean) => !open && emit('close')"
    >
        <DialogContent
            class="confirm-card form-card sm:max-w-[480px]"
            data-testid="barcode-label-dialog"
        >
            <DialogTitle>Print barcode label</DialogTitle>
            <ConfirmHero
                label="Barcode label"
                :value="sku?.skuCode"
                :detail="sku?.name"
            />
            <div class="form-panel">
                <DialogDescription
                    >For boxes, strips or shelves with no factory barcode.
                    Scanning it finds this SKU in stock take, receiving and the
                    Dispensary.</DialogDescription
                >
                <figure
                    v-if="sku && barcode"
                    class="mx-auto flex w-[15rem] flex-col gap-1 rounded-lg border border-border bg-white p-3 text-black"
                    aria-label="Label preview"
                >
                    <figcaption class="truncate text-xs font-semibold">
                        {{ sku.name }}
                    </figcaption>
                    <svg
                        :viewBox="`0 0 ${barcode.width} 40`"
                        preserveAspectRatio="none"
                        class="h-14 w-full"
                        role="img"
                        :aria-label="`Code 128 barcode of ${sku.skuCode}`"
                    >
                        <rect
                            v-for="bar in barcode.bars"
                            :key="bar.x"
                            :x="bar.x"
                            y="0"
                            :width="bar.w"
                            height="40"
                        />
                    </svg>
                    <p class="text-center text-xs tracking-wide">
                        {{ sku.skuCode }}
                    </p>
                </figure>
                <label class="grid gap-1 text-sm">
                    <span>Copies to print</span>
                    <Input
                        v-model="copies"
                        inputmode="numeric"
                        class="h-11 lg:h-9"
                        :aria-invalid="error !== ''"
                        data-testid="barcode-copies"
                    />
                </label>
                <p class="text-xs text-muted-foreground">
                    One sticker for each box, strip or shelf. Sticker
                    {{ LABEL_WIDTH_MM }} × {{ LABEL_HEIGHT_MM }} mm, Code 128.
                </p>
                <p v-if="error" class="text-sm text-destructive" role="alert">
                    {{ error }}
                </p>
            </div>
            <div class="confirm-actions">
                <Button type="button" variant="outline" @click="emit('close')"
                    >Cancel</Button
                >
                <Button
                    type="button"
                    :disabled="error !== ''"
                    data-testid="barcode-print"
                    @click="print"
                    >Print</Button
                >
            </div></DialogContent
        >
    </Dialog>
</template>
