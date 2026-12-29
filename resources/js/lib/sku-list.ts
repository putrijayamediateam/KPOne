import type { PackConversion } from '@/components/inventory/PackConversionBlock.vue';

/** One SKU as SkuEditDirectoryService sends it, shared by the SKUs page and the pop-ups on Product & service. */
export type Sku = {
    publicId: string;
    skuCode: string;
    barcode: string | null;
    packSize: string | null;
    purchaseUnit: string | null;
    legacyHidden: boolean;
    stockUnit: string;
    dispensingUnit: string;
    unitConversion: string;
    storageType: string;
    minimumTemperature: string | null;
    maximumTemperature: string | null;
    coldChainRequired: boolean;
    doNotFreeze: boolean;
    protectFromLight: boolean;
    batchTrackingRequired: boolean;
    expiryTrackingRequired: boolean;
    expiryAlertDays: number | null;
    active: boolean;
    lockVersion: number;
    unitsLocked: boolean;
    onHand: boolean;
    barcodeShared: boolean;
    packConversion: PackConversion;
    item: {
        publicId: string;
        code: string;
        genericName: string;
        brandName: string | null;
        active: boolean;
        lockVersion: number;
    };
};

export type SkuStatus = 'active' | 'inactive' | 'all' | 'no_barcode';

export type SkuListData = {
    branchName: string;
    canManage: boolean;
    counts: Record<SkuStatus, number>;
    filters: { q: string; status: SkuStatus };
    rows: Sku[];
    page: number;
    lastPage: number;
    total: number;
};

const storageTypes = [
    { value: 'ambient', label: 'Room temperature' },
    { value: 'refrigerated', label: 'Refrigerated' },
    { value: 'frozen', label: 'Frozen' },
];
// A value saved before this screen keeps showing, so editing never changes it silently.
export const storageOptions = (current: string) =>
    storageTypes.some((type) => type.value === current)
        ? storageTypes
        : [...storageTypes, { value: current, label: current }];
const storageLabel = (value: string) =>
    storageTypes.find((type) => type.value === value)?.label ?? value;
export const storageText = (sku: Sku) =>
    sku.minimumTemperature === null && sku.maximumTemperature === null
        ? storageLabel(sku.storageType)
        : `${storageLabel(sku.storageType)} · ${sku.minimumTemperature ?? '–'} to ${sku.maximumTemperature ?? '–'} °C`;
export const handlingOf = (sku: Sku): string[] => [
    ...(sku.coldChainRequired ? ['Cold chain'] : []),
    ...(sku.doNotFreeze ? ['Do not freeze'] : []),
    ...(sku.protectFromLight ? ['Protect from light'] : []),
];
