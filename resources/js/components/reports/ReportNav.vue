<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';

// The report list beside every report page, laid out as the demo's left card: grouped links, each with a small
// coloured badge. It is built in the browser from the permissions the page already receives (auth.permissions); each
// link is an existing route and the server still decides who may open it. Link names are KPOne's current names.
const page = usePage();
type Item = { label: string; href: string; badge: string; tone: string };
const groups = computed(() => {
    const granted: string[] =
        (page.props.auth as { permissions?: string[] } | undefined)
            ?.permissions ?? [];
    const defs: [string, [string, string, string, string, string][]][] = [
        [
            'MONEY',
            [
                [
                    'Daily summary',
                    '/reports/daily-summary',
                    'reports.daily_summary.view.branch',
                    'DS',
                    'bg-foreground text-background dark:bg-primary dark:text-primary-foreground',
                ],
                [
                    'Receipt Detail Report',
                    '/reports/transactions',
                    'reports.transactions.view.branch',
                    'TX',
                    'bg-[#e3f6f5] text-[#0b6f69] dark:bg-teal-950/70 dark:text-teal-200',
                ],
                [
                    'Invoice Detail Report',
                    '/reports/billing-detail',
                    'reports.patient_billing.view.branch',
                    'BD',
                    'bg-[#e8f0fe] text-[#1a4fa8] dark:bg-blue-950/70 dark:text-blue-200',
                ],
            ],
        ],
        [
            'PANEL AND STOCK',
            [
                [
                    'Panel summary',
                    '/reports/panel-summary',
                    'reports.panel_summary.view.branch',
                    'PS',
                    'bg-[#f1ecfd] text-[#5a32a8] dark:bg-violet-950/70 dark:text-violet-200',
                ],
                [
                    'Panel invoices',
                    '/panel-invoices',
                    'panel.invoices.export.branch',
                    'PI',
                    'bg-[#f1ecfd] text-[#5a32a8] dark:bg-violet-950/70 dark:text-violet-200',
                ],
                [
                    'Stock movement summary',
                    '/reports/stock-movement',
                    'reports.stock_movement.view.branch',
                    'SM',
                    'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-950/70 dark:text-amber-200',
                ],
                [
                    'Stock value and cost',
                    '/inventory/stock-value',
                    'inventory.valuation.view.organisation',
                    'SV',
                    'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-950/70 dark:text-amber-200',
                ],
            ],
        ],
    ];

    return defs
        .map(([title, items]) => ({
            title,
            items: items
                .filter(([, , permission]) => granted.includes(permission))
                .map(([label, href, , badge, tone]): Item => ({
                    label,
                    href,
                    badge,
                    tone,
                })),
        }))
        .filter((group) => group.items.length > 0);
});
const total = computed(() =>
    groups.value.reduce((sum, group) => sum + group.items.length, 0),
);
const here = computed(() => page.url.split('?')[0]);
// On a narrow screen the card becomes a row that scrolls sideways: bring the current report into view.
const strip = ref<HTMLElement | null>(null);
onMounted(() => {
    const row = strip.value;
    const current = row?.querySelector<HTMLElement>('[aria-current="page"]');

    if (row && current && row.scrollWidth > row.clientWidth) {
        row.scrollLeft =
            current.offsetLeft - (row.clientWidth - current.offsetWidth) / 2;
    }
});
</script>

<template>
    <nav
        v-if="total > 1"
        ref="strip"
        aria-label="Reports"
        class="kp-left flex min-h-0 w-full min-w-0 flex-none flex-row flex-wrap items-center gap-1 rounded-[26px] bg-card px-3 py-2 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)] max-sm:flex-nowrap max-sm:overflow-x-auto max-sm:[mask-image:linear-gradient(to_right,black_calc(100%-2.5rem),transparent)] min-[1760px]:w-60 min-[1760px]:flex-col min-[1760px]:flex-nowrap min-[1760px]:items-stretch min-[1760px]:gap-0.5 min-[1760px]:px-3 min-[1760px]:py-4"
    >
        <template v-for="group in groups" :key="group.title">
            <span
                class="hidden px-2 pt-2.5 pb-1 text-[11px] font-semibold tracking-[0.05em] text-muted-foreground min-[1760px]:block"
                >{{ group.title }}</span
            >
            <Link
                v-for="item in group.items"
                :key="item.href"
                :href="item.href"
                :aria-current="item.href === here ? 'page' : undefined"
                class="flex min-h-[42px] shrink-0 items-center gap-2.5 rounded-xl px-2 py-1 text-sm whitespace-nowrap text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :class="
                    item.href === here
                        ? 'bg-muted font-semibold shadow-[inset_3px_0_0_var(--primary)]'
                        : 'text-foreground/80 hover:bg-accent'
                "
            >
                <span
                    class="flex size-7 flex-none items-center justify-center rounded-[9px] text-[10.5px] font-bold"
                    :class="item.tone"
                    aria-hidden="true"
                    >{{ item.badge }}</span
                >
                <span class="flex-1 text-left">{{ item.label }}</span>
            </Link>
        </template>
    </nav>
</template>
