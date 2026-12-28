<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import type {
    MedicineLookup,
    MedicineLookupLine,
} from '@/types/panel-medicines';

/**
 * PNL-MED-2 (owner, 15 Dec 2026): one of our medicines, with each Panel's line and limits side by side from the lists in
 * force today. Billing and Panel page 9 (owner, 28 Dec 2026): the prototype's Look up card, on Medicine lists and on
 * Medicine lookup.
 */
const props = defineProps<{ lookup: MedicineLookup; url: string }>();

const open = ref(false);
const term = ref(props.lookup.search);
const busy = ref(false);
const find = () => {
    busy.value = true;
    router.get(
        props.url,
        term.value.trim() === '' ? {} : { q: term.value.trim() },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onSuccess: () => (open.value = false),
            onFinish: () => (busy.value = false),
        },
    );
};
const start = () => {
    term.value = props.lookup.search;
    open.value = true;
};

type Medicine = MedicineLookup['medicines'][number];
const lineText = (line: MedicineLookupLine) =>
    [line.name, line.strength, line.code].filter(Boolean).join(' · ');
const medicineName = (m: Medicine) =>
    m.strength && !m.name.includes(m.strength)
        ? `${m.name} ${m.strength}`
        : m.name;
const rowsOf = (medicine: Medicine) =>
    medicine.panels.flatMap((panel) =>
        panel.lines.map((line) => ({ panel: panel.panel, ...line })),
    );
const missing = (medicine: Medicine) =>
    props.lookup.panels
        .map((p) => p.panel)
        .filter((name) => !medicine.panels.some((p) => p.panel === name));
const lowest = (medicine: Medicine) =>
    rowsOf(medicine)
        .filter((r) => r.priceSen !== null)
        .sort((a, b) => (a.priceSen ?? 0) - (b.priceSen ?? 0))[0] ?? null;
const summary = (medicine: Medicine) => {
    const low = lowest(medicine);
    const total = props.lookup.panels.length;

    return (
        `On ${medicine.panels.length} of ${total} Panel${total === 1 ? '' : 's'}` +
        (low ? ` · lowest price limit ${low.price} (${low.panel})` : '')
    );
};
const qtyText = (line: MedicineLookupLine) =>
    line.qty ?? (line.maxQty ? `${line.maxQty} max` : null);

const nothing = computed(
    () =>
        props.lookup.search.trim().length >= 2 &&
        props.lookup.medicines.length === 0 &&
        props.lookup.unmatched.length === 0,
);
const card =
    'min-w-0 space-y-3 rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5';
const cell = 'px-2 py-3 align-top max-md:p-0';
</script>

<template>
    <section :class="card" data-testid="lookup-card">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1 basis-60">
                <h2 class="text-[16px] font-semibold">Look up</h2>
                <p class="text-[13px] text-muted-foreground">
                    <template v-if="lookup.panels.length === 0"
                        >No Panel has an approved medicine list in force
                        yet.</template
                    >
                    <template v-else
                        >Lists in force today:
                        {{
                            lookup.panels
                                .map(
                                    (p) =>
                                        `${p.panel} (${p.month}, from ${p.effectiveFrom})`,
                                )
                                .join(', ')
                        }}.</template
                    >
                </p>
            </div>
            <Button
                type="button"
                variant="outline"
                class="h-10 max-w-full rounded-full px-4 font-semibold"
                @click="start"
                ><span class="truncate"
                    >Search medicines{{
                        lookup.search ? `: ${lookup.search}` : ''
                    }}</span
                ></Button
            >
        </div>

        <p v-if="nothing" class="py-2 text-[13.5px] text-muted-foreground">
            No matches. Try another name or code.
        </p>

        <table
            v-if="lookup.medicines.length > 0"
            class="w-full table-fixed text-[13.5px] max-md:block"
            data-testid="lookup-table"
        >
            <thead
                class="text-left text-[12.5px] text-muted-foreground max-md:hidden"
            >
                <tr>
                    <th class="w-[27%] px-2 py-2 font-medium">Our medicine</th>
                    <th class="w-[15%] px-2 py-2 font-medium">Panel</th>
                    <th class="px-2 py-2 font-medium">Panel's line</th>
                    <th class="w-[11%] px-2 py-2 font-medium">Price limit</th>
                    <th class="w-[11%] px-2 py-2 font-medium">
                        Qty (ordinary)
                    </th>
                    <th class="w-[11%] px-2 py-2 font-medium">Per claim</th>
                </tr>
            </thead>
            <tbody
                v-for="medicine in lookup.medicines"
                :key="medicine.id"
                class="max-md:block"
            >
                <tr
                    v-for="(row, index) in rowsOf(medicine)"
                    :key="index"
                    class="border-t border-border/60 max-md:grid max-md:grid-cols-2 max-md:gap-x-3 max-md:gap-y-2 max-md:py-3"
                >
                    <td :class="cell" class="max-md:col-span-2">
                        <span class="font-semibold">{{
                            medicineName(medicine)
                        }}</span>
                        <span
                            v-if="index === 0"
                            class="block text-[12.5px] text-muted-foreground"
                            >{{ medicine.code }} · {{ summary(medicine) }}</span
                        >
                    </td>
                    <td :class="cell">{{ row.panel }}</td>
                    <td :class="cell">
                        <span class="wrap-anywhere">{{ lineText(row) }}</span>
                        <span class="block text-[12.5px] text-muted-foreground"
                            >{{ row.sheet
                            }}<template v-if="row.diagnosis">
                                · {{ row.diagnosis }}</template
                            ><template v-if="row.supplement">
                                · Supplement</template
                            ></span
                        >
                    </td>
                    <td :class="cell" class="tabular-nums">
                        <span class="text-xs text-muted-foreground md:hidden"
                            >Price limit </span
                        >{{ row.price ?? '–' }}
                    </td>
                    <td :class="cell" class="tabular-nums">
                        <span class="text-xs text-muted-foreground md:hidden"
                            >Qty (ordinary) </span
                        >{{ qtyText(row) ?? '–' }}
                    </td>
                    <td :class="cell" class="tabular-nums">
                        <span class="text-xs text-muted-foreground md:hidden"
                            >Per claim </span
                        >{{ row.perClaim ?? '–' }}
                    </td>
                </tr>
                <tr
                    v-if="rowsOf(medicine).length === 0"
                    class="border-t border-border/60 max-md:grid max-md:gap-1 max-md:py-3"
                >
                    <td :class="cell">
                        <span class="font-semibold">{{
                            medicineName(medicine)
                        }}</span>
                        <span
                            class="block text-[12.5px] text-muted-foreground"
                            >{{ medicine.code }}</span
                        >
                    </td>
                    <td :class="cell" class="text-muted-foreground" colspan="5">
                        Not matched to any Panel line yet. The Panel Officer
                        matches lines from each medicine list.
                    </td>
                </tr>
                <template v-else>
                    <tr
                        v-for="name in missing(medicine)"
                        :key="`m-${name}`"
                        class="border-t border-border/60 max-md:grid max-md:gap-1 max-md:py-3"
                        data-testid="lookup-missing"
                    >
                        <td :class="cell" class="font-semibold">
                            {{ medicineName(medicine) }}
                        </td>
                        <td :class="cell">{{ name }}</td>
                        <td
                            :class="cell"
                            class="text-muted-foreground"
                            colspan="4"
                        >
                            No matched line on this Panel's list yet.
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>

        <div
            v-if="lookup.unmatched.length > 0"
            class="border-t border-border/60 pt-3"
            data-testid="lookup-unmatched"
        >
            <h3 class="text-[14px] font-semibold">
                Panel lines not matched yet
            </h3>
            <ul class="divide-y divide-border/60 text-[13.5px]">
                <li
                    v-for="(line, index) in lookup.unmatched"
                    :key="index"
                    class="flex flex-wrap justify-between gap-x-4 gap-y-0.5 py-2"
                >
                    <span class="min-w-0">
                        <span class="font-medium wrap-anywhere">{{
                            lineText(line)
                        }}</span>
                        <span class="block text-[12.5px] text-muted-foreground"
                            >{{ line.panel }} · {{ line.sheet
                            }}<template v-if="line.diagnosis">
                                · {{ line.diagnosis }}</template
                            ></span
                        >
                    </span>
                    <span v-if="line.limits.length > 0">{{
                        line.limits.join(' · ')
                    }}</span>
                </li>
            </ul>
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="rounded-[22px] p-6 sm:max-w-[520px]">
                <form class="space-y-4" role="search" @submit.prevent="find">
                    <div>
                        <DialogTitle class="text-[20px] font-bold"
                            >Search medicines</DialogTitle
                        >
                        <DialogDescription class="text-[14px]"
                            >Panel medicine lookup</DialogDescription
                        >
                    </div>
                    <label class="grid gap-1 text-[13px] font-medium">
                        <span>Our medicine, or a Panel's name or code</span>
                        <Input
                            v-model="term"
                            type="search"
                            maxlength="80"
                            class="h-11 w-full rounded-[10px] !border-[1px] border-0 border-[#d2d2d7] bg-card px-3 text-[15px] font-normal dark:border-white/15"
                        />
                    </label>
                    <div class="flex justify-end gap-2 border-t pt-4">
                        <Button
                            type="button"
                            variant="outline"
                            class="h-11 rounded-full px-5 font-semibold"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="h-11 rounded-full px-6 font-semibold"
                            :disabled="busy"
                            >Look up</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </section>
</template>
