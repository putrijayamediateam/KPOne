<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { OperationalTable } from '@/components/ui/table';
import { formatDate } from '@/lib/presentation';
import { myr } from '@/types/billing';
import type { ReceiptRow } from '@/types/insights';

// Reports idea 4 (owner, 28 Dec 2026): one row a day, one column a payment method. Press a day for each method's figures.
const props = defineProps<{ rows: ReceiptRow[] }>();
const PER_PAGE = 10;

const received = computed(() =>
    props.rows.filter((row) => row.methodCode !== '(none)'),
);
// By code, not name: two methods may carry the same name.
const methods = computed(() => [
    ...new Map(received.value.map((row) => [row.methodCode, row.method])),
]);
const sum = (
    rows: ReceiptRow[],
    key: 'receiptsSen' | 'reversedSen' | 'netSen',
) => rows.reduce((total, row) => total + row[key], 0);
const net = (rows: ReceiptRow[], code: string) =>
    sum(
        rows.filter((row) => row.methodCode === code),
        'netSen',
    );
const days = computed(() =>
    [...new Set(received.value.map((row) => row.date))]
        .sort()
        .reverse()
        .map((date) => ({
            date,
            rows: received.value.filter((row) => row.date === date),
        })),
);

const open = ref<string | null>(null);
const page = ref(1);
const pages = computed(() =>
    Math.max(1, Math.ceil(days.value.length / PER_PAGE)),
);
const shown = computed(() =>
    days.value.slice((page.value - 1) * PER_PAGE, page.value * PER_PAGE),
);
watch(
    () => props.rows,
    () => {
        page.value = 1;
        open.value = null;
    },
);
</script>

<template>
    <section
        aria-labelledby="insights-receipt-days"
        class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
    >
        <h2 id="insights-receipt-days" class="mb-3 font-semibold">
            Receipts by day and payment method
        </h2>
        <p
            v-if="!days.length"
            class="py-6 text-center text-sm text-muted-foreground"
        >
            No receipts for this period.
        </p>
        <template v-else>
            <OperationalTable
                label="Receipts by day and payment method"
                :columns="methods.length + 3"
                fit
                class="rounded-none border-0 tabular-nums shadow-none [&_thead]:bg-transparent"
                min-width="640px"
            >
                <template #head>
                    <tr class="text-xs text-muted-foreground">
                        <th class="p-2 text-left font-medium">Date</th>
                        <th
                            v-for="[code, name] in methods"
                            :key="code"
                            class="p-2 text-right font-medium"
                        >
                            {{ name }}
                        </th>
                        <th class="p-2 text-right font-medium">Net received</th>
                        <th class="w-10" aria-label="Details"></th>
                    </tr>
                </template>
                <template #body>
                    <template v-for="day in shown" :key="day.date">
                        <tr
                            class="cursor-pointer border-b hover:bg-muted/40"
                            @click="open = open === day.date ? null : day.date"
                        >
                            <td class="p-2 font-medium whitespace-nowrap">
                                {{ formatDate(day.date) }}
                            </td>
                            <td
                                v-for="[code] in methods"
                                :key="code"
                                class="p-2 text-right whitespace-nowrap"
                            >
                                {{ myr(net(day.rows, code)) }}
                            </td>
                            <td
                                class="p-2 text-right font-semibold whitespace-nowrap"
                            >
                                {{ myr(sum(day.rows, 'netSen')) }}
                                <span
                                    v-if="sum(day.rows, 'reversedSen')"
                                    class="block text-xs font-normal text-muted-foreground"
                                    >{{
                                        myr(sum(day.rows, 'reversedSen'))
                                    }}
                                    reversed</span
                                >
                            </td>
                            <td class="text-right">
                                <button
                                    type="button"
                                    class="inline-flex size-8 cursor-pointer items-center justify-center rounded-full focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:size-11"
                                    :aria-expanded="open === day.date"
                                    :aria-label="`Details for ${formatDate(day.date)}`"
                                >
                                    <ChevronDown
                                        class="size-4 text-muted-foreground transition-transform"
                                        :class="
                                            open === day.date
                                                ? 'rotate-180'
                                                : ''
                                        "
                                        aria-hidden="true"
                                    />
                                </button>
                            </td>
                        </tr>
                        <tr
                            v-if="open === day.date"
                            class="border-b bg-muted/40"
                        >
                            <td :colspan="methods.length + 3" class="px-4 py-3">
                                <div
                                    class="grid gap-x-8 gap-y-3 sm:grid-cols-2 xl:grid-cols-4"
                                >
                                    <dl
                                        v-for="row in day.rows"
                                        :key="row.methodCode"
                                        class="grid grid-cols-[1fr_auto] gap-1 text-[13px]"
                                    >
                                        <dt class="col-span-2 font-semibold">
                                            {{ row.method }}
                                        </dt>
                                        <dt class="text-muted-foreground">
                                            Receipts
                                        </dt>
                                        <dd class="text-right">
                                            {{ myr(row.receiptsSen) }}
                                        </dd>
                                        <dt class="text-muted-foreground">
                                            Reversed
                                        </dt>
                                        <dd class="text-right">
                                            {{ myr(row.reversedSen) }}
                                        </dd>
                                        <dt class="text-muted-foreground">
                                            Net
                                        </dt>
                                        <dd class="text-right font-medium">
                                            {{ myr(row.netSen) }}
                                        </dd>
                                    </dl>
                                </div>
                            </td>
                        </tr>
                    </template>
                    <tr class="border-t-2 font-semibold">
                        <td class="p-2">Total</td>
                        <td
                            v-for="[code] in methods"
                            :key="code"
                            class="p-2 text-right whitespace-nowrap"
                        >
                            {{ myr(net(received, code)) }}
                        </td>
                        <td class="p-2 text-right whitespace-nowrap">
                            {{ myr(sum(received, 'netSen')) }}
                            <span
                                v-if="sum(received, 'reversedSen')"
                                class="block text-xs font-normal text-muted-foreground"
                                >{{
                                    myr(sum(received, 'reversedSen'))
                                }}
                                reversed</span
                            >
                        </td>
                        <td></td>
                    </tr>
                </template>
            </OperationalTable>
            <nav
                v-if="pages > 1"
                class="mt-3 flex items-center justify-between text-[13px] text-muted-foreground"
                aria-label="Receipt pages"
            >
                <Button
                    variant="outline"
                    class="rounded-full"
                    :disabled="page <= 1"
                    @click="page--"
                    >Previous</Button
                >
                Page {{ page }} of {{ pages }}
                <Button
                    variant="outline"
                    class="rounded-full"
                    :disabled="page >= pages"
                    @click="page++"
                    >Next</Button
                >
            </nav>
        </template>
    </section>
</template>
