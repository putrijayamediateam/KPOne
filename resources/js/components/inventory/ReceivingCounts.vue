<script setup lang="ts">
/** Inventory rebuild, Menu 4 (owner pick C, 15 Dec 2026): the counts above the PO receiving tabs; counts only. */
import { Link } from '@inertiajs/vue3';

export type ReceivingCountsData = {
    toReceive: number;
    partReceived: number;
    problemsOpen: number;
    arrived?: number;
};

defineProps<{ counts: ReceivingCountsData }>();
</script>

<template>
    <p
        class="flex flex-wrap items-center gap-x-3 gap-y-1 px-1 text-[12.5px] text-muted-foreground tabular-nums"
        data-testid="receiving-counts"
    >
        <Link href="/inventory/receiving" class="hover:text-foreground"
            >{{ counts.toReceive }}
            {{ counts.toReceive === 1 ? 'order' : 'orders' }} to receive</Link
        >
        <Link href="/inventory/receiving" class="hover:text-foreground"
            >{{ counts.partReceived }} part received</Link
        >
        <Link
            v-if="counts.arrived !== undefined"
            href="/inventory/receiving"
            class="hover:text-foreground"
            :class="counts.arrived > 0 ? 'font-medium text-foreground' : ''"
            >{{ counts.arrived }} arrived, waiting to receive</Link
        >
        <span aria-hidden="true">·</span>
        <span :class="counts.problemsOpen > 0 ? 'font-medium text-warning' : ''"
            >{{ counts.problemsOpen }} delivery
            {{ counts.problemsOpen === 1 ? 'problem' : 'problems' }} open</span
        >
    </p>
</template>
