<script setup lang="ts">
/**
 * Inventory rebuild, Menu 3 (owner pick C, 15 Dec 2026): one line of counts under the Purchasing tabs, for this
 * branch: supplier bills by due date (only for people who may see bills), transfers waiting and this month's purchase
 * orders received. Counts only, no money; each count links to the page that has the list.
 */
import { Link } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { requestJson } from '@/lib/json-client';

type Activity = {
    bills: {
        notDue: number;
        dueSoon: number;
        overdue: number;
        paidThisMonth: number;
    } | null;
    dueSoonDays: number;
    transfersWaiting: number;
    orders: { received: number; total: number };
    month: string;
};

const activity = ref<Activity | null>(null);

onMounted(() => {
    requestJson<Activity>('/inventory/purchasing/activity')
        .then((result) => (activity.value = result))
        .catch(() => (activity.value = null));
});
</script>

<template>
    <p
        v-if="activity"
        class="flex flex-wrap items-center gap-x-3 gap-y-1 px-1 text-[12.5px] text-muted-foreground tabular-nums"
        data-testid="purchasing-activity"
    >
        <template v-if="activity.bills">
            <Link
                href="/inventory/supplier-invoices?pay=unpaid"
                class="hover:text-foreground"
                >Bills: {{ activity.bills.notDue }} not yet due</Link
            >
            <Link
                href="/inventory/supplier-invoices?pay=unpaid"
                class="hover:text-foreground"
                :class="
                    activity.bills.dueSoon > 0 ? 'font-medium text-warning' : ''
                "
                >{{ activity.bills.dueSoon }} due in
                {{ activity.dueSoonDays }} days</Link
            >
            <Link
                href="/inventory/supplier-invoices?pay=overdue"
                class="hover:text-foreground"
                :class="
                    activity.bills.overdue > 0
                        ? 'font-medium text-destructive'
                        : ''
                "
                >{{ activity.bills.overdue }} overdue</Link
            >
            <Link
                href="/inventory/supplier-invoices?pay=paid"
                class="hover:text-foreground"
                >{{ activity.bills.paidThisMonth }} paid this month</Link
            >
            <span aria-hidden="true">·</span>
        </template>
        <Link
            href="/inventory/transfers"
            class="hover:text-foreground"
            :class="
                activity.transfersWaiting > 0
                    ? 'font-medium text-foreground'
                    : ''
            "
            >{{ activity.transfersWaiting }}
            {{ activity.transfersWaiting === 1 ? 'transfer' : 'transfers' }}
            waiting</Link
        >
        <span aria-hidden="true">·</span>
        <Link href="/inventory/purchase-orders" class="hover:text-foreground"
            >POs received {{ activity.orders.received }} of
            {{ activity.orders.total }} ({{ activity.month }})</Link
        >
    </p>
</template>
