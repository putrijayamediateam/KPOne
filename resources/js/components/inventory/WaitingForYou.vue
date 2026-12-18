<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed } from 'vue';

/**
 * Inventory build, slice 3 (owner, 18 Dec 2026, "setuju" to the prototype's "Waiting for you" box): on the Stock list,
 * what waits for this person's action, each with its count, linking to the page where it is done; then the alerts.
 * The server decides each count from the person's permissions; the alerts count the low-stock and expiring lists the
 * page already holds.
 */
export type WaitingItem = {
    key: string;
    label: string;
    count: number;
    href: string;
};

const props = defineProps<{
    items: WaitingItem[];
    lowStock: Array<Record<string, string | null>>;
    expiringBatches: Array<Record<string, string>>;
}>();

const distinct = (rows: Array<Record<string, string | null>>): number =>
    new Set(rows.map((row) => row.sku)).size;

const alerts = computed(() =>
    [
        {
            key: 'low',
            label: 'Products at or below reorder level',
            count: distinct(props.lowStock),
            href: '/inventory/reorder-suggestions',
            tone: 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
        },
        {
            key: 'expiring',
            label: 'SKUs expiring within 3 months',
            count: distinct(props.expiringBatches),
            href: '/inventory/stock-review',
            tone: 'bg-red-500/10 text-red-700 dark:text-red-300',
        },
    ].filter((alert) => alert.count > 0),
);
</script>

<template>
    <section
        class="rounded-2xl bg-card px-4 py-3.5 shadow-card dark:ring-1 dark:ring-white/5"
        aria-labelledby="waiting-for-you-title"
        data-testid="waiting-for-you"
    >
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="waiting-for-you-title" class="text-base font-semibold">
                Waiting for you
            </h2>
            <p class="text-xs text-muted-foreground">
                From what your role can do
            </p>
        </div>
        <ul v-if="items.length > 0" class="mt-2.5 flex flex-wrap gap-2">
            <li v-for="item in items" :key="item.key">
                <Link
                    :href="item.href"
                    class="inline-flex min-h-11 items-center gap-2 rounded-full border border-primary/35 py-1.5 pr-3.5 pl-1.5 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    :data-testid="`waiting-${item.key}`"
                    ><span
                        class="rounded-full bg-primary px-2 py-px text-xs text-primary-foreground tabular-nums"
                        >{{ item.count }}</span
                    >{{ item.label
                    }}<ChevronRight
                        class="size-3.5 text-primary"
                        aria-hidden="true"
                /></Link>
            </li>
        </ul>
        <p
            v-else
            class="mt-2 text-[13px] text-emerald-700 dark:text-emerald-400"
        >
            Nothing is waiting for you.
        </p>
        <div
            v-if="alerts.length > 0"
            class="mt-2.5 flex flex-wrap items-center gap-2 border-t border-border pt-2.5"
        >
            <span class="text-xs text-muted-foreground">Alerts</span>
            <Link
                v-for="alert in alerts"
                :key="alert.key"
                :href="alert.href"
                class="inline-flex min-h-11 items-center rounded-full px-3 text-xs font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                :class="alert.tone"
                :data-testid="`waiting-alert-${alert.key}`"
                >{{ alert.label }}: {{ alert.count }}</Link
            >
        </div>
    </section>
</template>
