<script setup lang="ts">
// Owner decision 2 Dec 2026: the "Net pay =" line on the payslip and the payroll run, in the order the server works it
// out (PayrollRunCalculator: earnings - deductions - employee contributions - MTD (PCB) + refunds). Display only: every
// figure is a server total, nothing is recalculated here. Wording to be confirmed by the HR Manager.
import { myr } from '@/types/billing';

defineProps<{
    totals: {
        earnings: number;
        deduction: number;
        refund: number;
        employee: number;
        mtd: number;
        net: number;
    };
}>();
</script>

<template>
    <p
        class="text-xs break-words text-muted-foreground tabular-nums print:text-black"
        data-test="net-pay-line"
    >
        Net pay = Earnings {{ myr(totals.earnings) }} − Deductions
        {{ myr(totals.deduction) }} − Employee contributions
        {{ myr(totals.employee) }} − MTD (PCB) {{ myr(totals.mtd) }} + Refunds
        {{ myr(totals.refund) }} =
        <span class="font-semibold text-foreground print:text-black">{{
            myr(totals.net)
        }}</span>
    </p>
</template>
