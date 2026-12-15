<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { EmptyState } from '@/components/ui/state';

/**
 * PNL-MED-2 (owner, 15 Dec 2026): look one of our medicines up and see each Panel's code and limits side by side, from
 * every Panel's list in force today. Panel lines nobody has matched yet are listed under it.
 */
type PanelLine = {
    sheet: string;
    code: string | null;
    name: string;
    strength: string | null;
    unit: string | null;
    diagnosis: string | null;
    limits: string[];
    price: string | null;
    priceSen: number | null;
    qty: string | null;
    maxQty: string | null;
    perClaim: string | null;
    supplement: boolean;
};

const props = defineProps<{
    search: string;
    panels: { panel: string; month: string; effectiveFrom: string | null }[];
    medicines: {
        id: string;
        code: string;
        name: string;
        strength: string | null;
        panels: { panel: string; lines: PanelLine[] }[];
    }[];
    unmatched: (PanelLine & { panel: string })[];
}>();

const term = ref(props.search);
const find = () =>
    router.get(
        '/panel-medicines',
        term.value.trim() === '' ? {} : { q: term.value.trim() },
        { preserveState: true, replace: true },
    );
const lineText = (line: PanelLine) =>
    [line.code, line.name, line.strength].filter(Boolean).join(' · ');
const medicineName = (m: { name: string; strength: string | null }) =>
    m.strength && !m.name.includes(m.strength)
        ? `${m.name} ${m.strength}`
        : m.name;

type Medicine = (typeof props.medicines)[number];
const rows = (medicine: Medicine) =>
    medicine.panels.flatMap((panel) =>
        panel.lines.map((line) => ({ panel: panel.panel, ...line })),
    );
const missing = (medicine: Medicine) =>
    props.panels
        .map((p) => p.panel)
        .filter((name) => !medicine.panels.some((p) => p.panel === name));
const lowest = (medicine: Medicine) => {
    const prices = rows(medicine).filter((r) => r.priceSen !== null);

    return prices.length === 0
        ? null
        : prices.reduce((a, b) =>
              (b.priceSen ?? 0) < (a.priceSen ?? 0) ? b : a,
          );
};
const qtyText = (line: PanelLine) =>
    line.qty ?? (line.maxQty ? `${line.maxQty} max` : null);
</script>

<template>
    <Head title="Panel medicine lookup" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <header>
            <h1
                class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
            >
                Panel claims
            </h1>
        </header>
        <PanelHubTabs hub="claims" current="lookup" />

        <section
            class="grid gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
        >
            <form
                class="flex flex-wrap items-center gap-2"
                role="search"
                @submit.prevent="find"
            >
                <Input
                    v-model="term"
                    type="search"
                    placeholder="Our medicine, or a Panel's name or code"
                    aria-label="Search medicines"
                    class="h-9 w-80 max-w-full"
                />
                <Button type="submit">Look up</Button>
            </form>
            <p class="text-[13px] text-muted-foreground">
                <template v-if="panels.length === 0"
                    >No Panel has an approved medicine list in force
                    yet.</template
                >
                <template v-else>
                    Lists in force today:
                    {{
                        panels
                            .map(
                                (p) =>
                                    `${p.panel} (${p.month}, from ${p.effectiveFrom})`,
                            )
                            .join(', ')
                    }}.
                </template>
            </p>
        </section>

        <EmptyState
            v-if="
                search.trim().length >= 2 &&
                medicines.length === 0 &&
                unmatched.length === 0
            "
            title="No matches"
            description="No matches. Try another name or code."
        />

        <!-- Owner's pick C (16 Dec 2026): one row per Panel line, the limits in columns, so Panels compare at a glance. -->
        <section
            v-for="medicine in medicines"
            :key="medicine.id"
            class="min-w-0 overflow-hidden rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
            data-testid="lookup-table"
        >
            <div class="grid gap-1 bg-[#006ae0] px-4 py-3 text-white">
                <h2
                    class="flex flex-wrap items-baseline gap-x-2 text-base font-semibold"
                >
                    {{ medicineName(medicine) }}
                    <span class="font-mono text-xs font-normal text-white/70">{{
                        medicine.code
                    }}</span>
                </h2>
                <p class="text-[13px] text-white/85">
                    On {{ medicine.panels.length }} of
                    {{ panels.length }} Panel{{ panels.length === 1 ? '' : 's'
                    }}<template v-if="lowest(medicine)">
                        · lowest price limit {{ lowest(medicine)?.price }} ({{
                            lowest(medicine)?.panel
                        }})</template
                    >
                </p>
            </div>

            <div class="px-4 pb-2 text-[13px]">
                <div
                    class="hidden grid-cols-[minmax(0,1.2fr)_minmax(0,2fr)_6rem_7rem_6rem] gap-3 border-b border-border/60 py-2 text-xs text-muted-foreground sm:grid"
                >
                    <span>Panel</span><span>Panel's line</span
                    ><span>Price limit</span><span>Qty (ordinary)</span
                    ><span>Per claim</span>
                </div>
                <div
                    v-for="(row, index) in rows(medicine)"
                    :key="index"
                    class="grid gap-x-3 gap-y-0.5 border-b border-border/60 py-2 last:border-0 sm:grid-cols-[minmax(0,1.2fr)_minmax(0,2fr)_6rem_7rem_6rem] sm:items-baseline"
                >
                    <span class="font-semibold">{{ row.panel }}</span>
                    <span class="grid min-w-0">
                        <span class="truncate" :title="lineText(row)">{{
                            lineText(row)
                        }}</span>
                        <span class="truncate text-xs text-muted-foreground"
                            >{{ row.sheet
                            }}<template v-if="row.diagnosis">
                                · {{ row.diagnosis }}</template
                            ><template v-if="row.supplement">
                                · Supplement</template
                            ></span
                        >
                    </span>
                    <span class="tabular-nums"
                        ><span class="text-xs text-muted-foreground sm:hidden"
                            >Price </span
                        >{{ row.price ?? '–' }}</span
                    >
                    <span class="tabular-nums"
                        ><span class="text-xs text-muted-foreground sm:hidden"
                            >Qty </span
                        >{{ qtyText(row) ?? '–' }}</span
                    >
                    <span class="tabular-nums"
                        ><span class="text-xs text-muted-foreground sm:hidden"
                            >Per claim </span
                        >{{ row.perClaim ?? '–' }}</span
                    >
                </div>
                <p
                    v-if="rows(medicine).length === 0"
                    class="py-2 text-muted-foreground"
                >
                    Not matched to any Panel line yet. The Panel Officer matches
                    lines from each medicine list.
                </p>
                <div
                    v-for="name in rows(medicine).length > 0
                        ? missing(medicine)
                        : []"
                    :key="`m-${name}`"
                    class="grid gap-x-3 border-b border-border/60 py-2 last:border-0 sm:grid-cols-[minmax(0,1.2fr)_minmax(0,2fr)]"
                    data-testid="lookup-missing"
                >
                    <span class="font-semibold">{{ name }}</span>
                    <span class="text-muted-foreground"
                        >No matched line on this Panel's list yet.</span
                    >
                </div>
            </div>
        </section>

        <section
            v-if="unmatched.length > 0"
            class="grid gap-2 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            data-testid="lookup-unmatched"
        >
            <h2 class="text-base font-semibold">Panel lines not matched yet</h2>
            <div
                v-for="(line, index) in unmatched"
                :key="index"
                class="grid gap-0.5 border-t border-border/60 pt-2 text-[13px] first-of-type:border-0"
            >
                <span class="text-xs text-muted-foreground"
                    >{{ line.panel }} · {{ line.sheet
                    }}<template v-if="line.diagnosis">
                        · {{ line.diagnosis }}</template
                    ></span
                >
                <span class="font-medium">{{ lineText(line) }}</span>
                <span v-if="line.limits.length > 0">{{
                    line.limits.join(' · ')
                }}</span>
            </div>
        </section>
    </main>
</template>
