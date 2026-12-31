<script setup lang="ts">
/**
 * HR-15g: one locum's month statement, shared by the Locum pay page and My pay statement: the shifts, then any
 * corrections. A phone shows one card per shift. Only HR (canEdit) sees the "Mark not worked" and "Remove" links; they
 * emit to the page, which sends the request.
 */
import { OperationalTable } from '@/components/ui/table';
import type {
    Correction,
    Line,
    Statement,
} from '@/composables/hr/useLocumPayPage';
import { HR_CHIP, HR_LINK, HR_TABLE } from '@/lib/hr-ui';

defineProps<{
    statement: Statement;
    canEdit?: boolean;
    busyId?: string | null;
    /** The locum's own view: a total that is not paid yet is not final. */
    own?: boolean;
}>();
const emit = defineEmits<{
    notWorked: [line: Line];
    countAgain: [line: Line];
    removeCorrection: [item: Correction];
}>();

// A missing rate is unknown, never RM 0.00 (Daniel, 1).
const pending = 'Rate missing';
</script>

<template>
    <div class="flex min-w-0 flex-col gap-3" data-test="locum-statement">
        <p
            v-if="statement.lines.length === 0"
            class="py-2 text-[13.5px] text-muted-foreground"
        >
            No approved shifts this month.
        </p>
        <OperationalTable
            v-else
            label="Shifts this month"
            :columns="canEdit ? 5 : 4"
            fit
            min-width="600px"
            :class="HR_TABLE"
            data-test="locum-statement-table"
        >
            <template #head>
                <tr>
                    <th scope="col">Date</th>
                    <th scope="col">Branch</th>
                    <th scope="col">Calculation</th>
                    <th scope="col" class="text-right">Amount</th>
                    <th v-if="canEdit" scope="col">
                        <span class="sr-only">Action</span>
                    </th>
                </tr>
            </template>
            <template #body>
                <tr
                    v-for="line in statement.lines"
                    :key="line.shiftId"
                    :class="line.notWorked && 'text-muted-foreground'"
                    data-test="locum-line"
                >
                    <td>
                        <span class="font-semibold whitespace-nowrap">{{
                            line.dateLabel
                        }}</span>
                        <span
                            class="block text-[12.5px] whitespace-nowrap text-muted-foreground tabular-nums"
                            >{{ line.time }}</span
                        >
                    </td>
                    <td>{{ line.branch }}</td>
                    <td class="tabular-nums">
                        <template v-if="line.notWorked"
                            >Not worked: {{ line.notWorked.reason }}</template
                        >
                        <template v-else-if="line.noRate"
                            ><span :class="HR_CHIP.red">{{ pending }}</span>
                            <span class="ml-1.5 text-muted-foreground">{{
                                line.hours
                            }}</span></template
                        >
                        <template v-else>{{ line.basis }}</template>
                    </td>
                    <td
                        class="text-right font-semibold whitespace-nowrap tabular-nums"
                    >
                        {{ line.amountLabel }}
                    </td>
                    <td v-if="canEdit" class="text-right whitespace-nowrap">
                        <button
                            v-if="line.notWorked"
                            type="button"
                            :class="HR_LINK.blue"
                            :disabled="busyId === line.shiftId"
                            :aria-label="`Count the shift on ${line.dateLabel} again`"
                            @click="emit('countAgain', line)"
                        >
                            Count again
                        </button>
                        <button
                            v-else
                            type="button"
                            :class="HR_LINK.blue"
                            :aria-label="`Mark the shift on ${line.dateLabel} not worked`"
                            data-test="locum-not-worked"
                            @click="emit('notWorked', line)"
                        >
                            Mark not worked
                        </button>
                    </td>
                </tr>
            </template>
        </OperationalTable>

        <section
            v-if="statement.corrections.length > 0"
            aria-labelledby="locum-corrections-heading"
            class="border-t border-border/60 px-3 pt-3"
        >
            <h3
                id="locum-corrections-heading"
                class="text-[14.5px] font-semibold"
            >
                Corrections
            </h3>
            <ul class="divide-y divide-border/60">
                <li
                    v-for="(item, i) in statement.corrections"
                    :key="item.id ?? i"
                    class="flex min-h-11 flex-wrap items-center gap-x-4 gap-y-1 py-1.5 text-[13.5px]"
                    data-test="locum-correction"
                >
                    <span class="min-w-0 flex-1 basis-40"
                        >{{ item.reason
                        }}<template v-if="item.forMonth">
                            ({{ item.forMonth }})</template
                        ></span
                    >
                    <span
                        class="font-semibold whitespace-nowrap tabular-nums"
                        >{{ item.amountLabel }}</span
                    >
                    <button
                        v-if="canEdit"
                        type="button"
                        :class="HR_LINK.red"
                        :disabled="busyId === item.id"
                        :aria-label="`Remove the correction ${item.reason}, ${item.amountLabel}`"
                        @click="emit('removeCorrection', item)"
                    >
                        Remove
                    </button>
                </li>
            </ul>
        </section>

        <div
            class="flex items-baseline justify-between gap-3 border-t border-border px-3 pt-3"
            data-test="locum-statement-total"
        >
            <span class="text-[14px] font-semibold">{{
                statement.paid && statement.payment
                    ? `Paid on ${statement.payment.paidOnLabel}`
                    : own
                      ? 'Total so far (not final until paid)'
                      : 'Total so far'
            }}</span>
            <span
                class="text-[17px] font-bold whitespace-nowrap tabular-nums"
                >{{ statement.totalLabel }}</span
            >
        </div>
        <p
            v-if="statement.payment"
            class="px-3 text-[12.5px] text-muted-foreground"
            data-test="locum-statement-payment"
        >
            Paid outside KPJaya<template v-if="statement.payment.reference">
                · reference {{ statement.payment.reference }}</template
            ><template v-if="statement.payment.paidBy">
                · recorded by {{ statement.payment.paidBy }}</template
            >. This month is locked.
        </p>
    </div>
</template>
