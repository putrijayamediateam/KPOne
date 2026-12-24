<script setup lang="ts">
import { computed } from 'vue';
import { myr } from '@/types/billing';
import type { BillingPage } from '@/types/billing';

const props = defineProps<{
    lines: NonNullable<BillingPage['invoice']>['lines'];
    /** The Panel's name, for the "Who pays" chips on a Panel visit. */
    panel?: string | null;
    /** Gaya 2 (owner pick, 24 Dec 2026): two-line rows (name, then quantity × rate) with the amount on the right. */
    list?: boolean;
}>();

// "1.000" reads as "1" in the list; the table keeps the saved form.
const qty = (quantity: string) => String(Number(quantity));

// Page 5 (prototype): who pays shows only when the server split the lines (a Panel visit).
const showPayer = computed(() => props.lines.some((line) => line.payer));
</script>

<template>
    <ul
        v-if="list && lines.length"
        class="mt-3 px-5"
        data-testid="billing-charge-rows"
        aria-label="Invoice charges"
    >
        <li
            v-for="(line, index) in lines"
            :key="index"
            class="flex items-center gap-3 border-t border-[#f0f2f6] py-3 dark:border-border"
            :class="line.inPackage && 'pl-4'"
            data-testid="billing-charge-row"
        >
            <div class="min-w-0 flex-1">
                <p class="font-semibold break-words">{{ line.name }}</p>
                <p class="text-[12.5px] text-muted-foreground tabular-nums">
                    {{ qty(line.quantity) }} {{ line.unit }} ×
                    {{ myr(line.unitPriceSen) }}
                </p>
            </div>
            <span
                v-if="line.payer"
                class="inline-flex rounded-full px-2 py-0.5 text-[12px] font-semibold whitespace-nowrap"
                :class="
                    line.payer === 'panel'
                        ? 'bg-primary/10 text-primary'
                        : 'bg-warning-wash text-warning-strong'
                "
                >{{
                    line.payer === 'panel'
                        ? `${panel ?? 'Panel'} pays`
                        : 'Patient pays'
                }}</span
            >
            <span class="font-bold whitespace-nowrap tabular-nums">{{
                myr(line.totalSen)
            }}</span>
        </li>
    </ul>
    <div v-else-if="lines.length" class="overflow-x-auto px-4">
        <table
            class="w-full text-[13px]"
            data-testid="billing-charge-rows"
            aria-label="Invoice charges"
        >
            <thead>
                <tr class="text-left text-[12px] text-muted-foreground">
                    <th class="py-2 pr-3 font-medium">Item</th>
                    <th class="py-2 pr-3 font-medium">Qty</th>
                    <th class="py-2 pr-3 font-medium">Rate</th>
                    <th class="py-2 pr-3 font-medium">Total</th>
                    <th v-if="showPayer" class="py-2 font-medium">Who pays</th>
                </tr>
            </thead>
            <tbody class="divide-y border-t">
                <tr
                    v-for="(line, index) in lines"
                    :key="index"
                    class="align-middle"
                    data-testid="billing-charge-row"
                >
                    <td
                        class="py-3 pr-3 break-words"
                        :class="line.inPackage ? 'pl-6' : 'font-medium'"
                    >
                        {{ line.name }}
                    </td>
                    <td class="py-3 pr-3 whitespace-nowrap tabular-nums">
                        {{ line.quantity }} {{ line.unit }}
                    </td>
                    <td class="py-3 pr-3 whitespace-nowrap tabular-nums">
                        {{ myr(line.unitPriceSen) }}
                    </td>
                    <td
                        class="py-3 pr-3 font-semibold whitespace-nowrap tabular-nums"
                    >
                        {{ myr(line.totalSen) }}
                    </td>
                    <td v-if="showPayer" class="py-3 whitespace-nowrap">
                        <span
                            v-if="line.payer"
                            class="inline-flex rounded-full px-2 py-0.5 text-[12px] font-semibold"
                            :class="
                                line.payer === 'panel'
                                    ? 'bg-primary/10 text-primary'
                                    : 'bg-warning-wash text-warning-strong'
                            "
                            >{{
                                line.payer === 'panel'
                                    ? `${panel ?? 'Panel'} pays`
                                    : 'Patient pays'
                            }}</span
                        >
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    <p v-else class="px-4 py-6 text-xs text-muted-foreground">
        No itemized lines in this authorized view.
    </p>
</template>
