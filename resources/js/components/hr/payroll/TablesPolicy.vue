<script setup lang="ts">
// Tables, a part of HR Policies: one card for each statutory table and PCB (MTD) schedule; the bands, the source and
// who entered it are in the pop-up, with Check, Reject and Withdraw (owner pick 2B, 28 Dec 2026).
import { computed, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import { day, on, tableWords } from '@/components/hr/payroll/types';
import type {
    MtdSchedule,
    StatutoryTable,
    TableStatus,
} from '@/components/hr/payroll/types';
import PolicyFacts from '@/components/hr/policies/PolicyFacts.vue';
import PolicyTable from '@/components/hr/policies/PolicyTable.vue';
import PolicyTile from '@/components/hr/policies/PolicyTile.vue';
import { Button } from '@/components/ui/button';
import { StatusBadge } from '@/components/ui/status';
import { dots, HR_LINK, HR_ROW } from '@/lib/hr-ui';

const props = defineProps<{
    tables: StatutoryTable[];
    mtdSchedules: MtdSchedule[];
}>();
const emit = defineEmits<{
    enterTable: [];
    enterMtd: [];
    decideTable: [table: StatutoryTable, action: 'check' | 'reject'];
    decideMtd: [schedule: MtdSchedule, action: 'check' | 'reject'];
    withdrawTable: [table: StatutoryTable];
    withdrawMtd: [schedule: MtdSchedule];
}>();

type Item =
    { kind: 'table'; row: StatutoryTable } | { kind: 'mtd'; row: MtdSchedule };
const items = computed<Item[]>(() => [
    ...[...props.tables]
        .sort((a, b) => ORDER.indexOf(a.scheme) - ORDER.indexOf(b.scheme))
        .map((row): Item => ({ kind: 'table', row })),
    ...props.mtdSchedules.map((row): Item => ({ kind: 'mtd', row })),
]);
const live = (item: Item) => ['entered', 'checked'].includes(item.row.status);
// Tables that no longer count stay one press away.
const showEarlier = ref(false);
const earlier = computed(() => items.value.filter((i) => !live(i)));
const shown = computed(() =>
    showEarlier.value ? items.value : items.value.filter(live),
);
const noMtd = computed(
    () => !items.value.some((i) => i.kind === 'mtd' && live(i)),
);

const zero = (part: string) => /^(RM\s*)?0(\.0+)?\s*%?$/.test(part);
const short = (part: string) =>
    part.replace(/(\.\d*?)0+(?=\s*%)/, '$1').replace(/\.(?=\s*%)/, '');
const ORDER = ['epf', 'socso', 'eis', 'hrd'];
const tile = (item: Item) => {
    if (item.kind === 'mtd') {
        const m = item.row;

        return {
            title: 'PCB (MTD)',
            value: String(m.year),
            unit: `${m.rows.length} income bands`,
            detail: `Nothing deducted below ${m.minimum}`,
        };
    }

    const t = item.row;
    const first = t.rows[0];
    const parts = first
        ? ([
              ['staff', first.employee],
              ['clinic', first.employer],
          ].filter(([, part]) => !zero(part)) as [string, string][])
        : [];

    return {
        title: t.schemeLabel,
        value: parts.map(([, part]) => short(part)).join(' + ') || 'Nil',
        unit: dots(
            parts.map(([who]) => who).join(' + '),
            t.rows.length > 1 && `first of ${t.rows.length} bands`,
        ),
        detail: dots(t.category, `from ${day(t.effectiveFrom)}`),
    };
};
const words = (row: { status: TableStatus; reason: string | null }) =>
    row.reason
        ? `${tableWords[row.status]}: ${row.reason}`
        : tableWords[row.status];
const badge = (status: TableStatus) =>
    status === 'checked'
        ? 'success'
        : status === 'entered'
          ? 'warning'
          : 'neutral';

const open = ref<Item | null>(null);
const table = computed(() =>
    open.value?.kind === 'table' ? open.value.row : null,
);
const mtd = computed(() =>
    open.value?.kind === 'mtd' ? open.value.row : null,
);
const history = computed(() => {
    const row = open.value?.row;

    return row
        ? dots(
              `Entered by ${row.enteredBy} on ${on(row.enteredAt)}`,
              row.decidedBy &&
                  row.decidedAt &&
                  `${row.status === 'rejected' ? 'Rejected' : 'Checked'} by ${row.decidedBy} on ${on(row.decidedAt)}`,
          )
        : '';
});
const heads = computed(() =>
    mtd.value
        ? [
              'From (M)',
              'To',
              'Rate (R)',
              'Tax on M, cat. 1 and 3',
              'Tax on M, cat. 2',
          ]
        : ['Wages from', 'To', 'Employee', 'Employer'],
);
const bands = computed<string[][]>(() =>
    mtd.value
        ? mtd.value.rows.map((r) => [
              r.from,
              r.to ?? 'and above',
              r.rate,
              r.baseCat13,
              r.baseCat2,
          ])
        : (table.value?.rows ?? []).map((r) => [
              r.from,
              r.to ?? 'and above',
              r.employee,
              r.employer,
          ]),
);
// The confirm pop-up opens on its own, so this one closes first.
const decide = (action: 'check' | 'reject') => {
    const item = open.value;
    open.value = null;

    if (item?.kind === 'table') {
        emit('decideTable', item.row, action);
    } else if (item) {
        emit('decideMtd', item.row, action);
    }
};
const withdraw = () => {
    const item = open.value;
    open.value = null;

    if (item?.kind === 'table') {
        emit('withdrawTable', item.row);
    } else if (item) {
        emit('withdrawMtd', item.row);
    }
};
</script>

<template>
    <div
        class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
        data-test="statutory-tables"
    >
        <PolicyTile
            v-for="item in shown"
            :key="`${item.kind}-${item.row.id}`"
            v-bind="tile(item)"
            :quiet="!live(item)"
            :data-test="
                item.kind === 'mtd' ? 'mtd-schedule' : 'statutory-table'
            "
        >
            <template #chip
                ><StatusBadge
                    :status="item.row.status"
                    :label="tableWords[item.row.status]"
                    :tone="badge(item.row.status)"
            /></template>
            <Button
                type="button"
                variant="outline"
                :class="HR_ROW"
                :aria-label="`${item.row.canDecide ? 'Check' : 'View'} ${tile(item).title}, ${tile(item).detail}`"
                data-test="table-open"
                @click="open = item"
                >{{ item.row.canDecide ? 'Check' : 'View' }}</Button
            >
        </PolicyTile>
        <PolicyTile
            v-if="noMtd"
            title="PCB (MTD)"
            value="Not entered"
            detail="Typed by hand on each run"
            quiet
            data-test="mtd-missing"
        >
            <template #chip
                ><StatusBadge
                    status="missing"
                    label="Not entered yet"
                    tone="warning"
            /></template>
            <Button
                type="button"
                variant="outline"
                :class="HR_ROW"
                aria-label="Enter a PCB (MTD) schedule"
                data-test="mtd-enter"
                @click="emit('enterMtd')"
                >Enter</Button
            >
        </PolicyTile>
        <div
            class="flex min-h-[7.5rem] flex-wrap items-center justify-center gap-2 rounded-[18px] border-[1.5px] border-dashed border-foreground/20 p-4"
        >
            <Button
                type="button"
                class="min-h-11 sm:min-h-9"
                data-test="table-enter"
                @click="emit('enterTable')"
                >Enter a table</Button
            >
            <Button
                v-if="!noMtd"
                type="button"
                variant="outline"
                class="min-h-11 sm:min-h-9"
                data-test="mtd-enter"
                @click="emit('enterMtd')"
                >Enter a PCB schedule</Button
            >
        </div>
    </div>
    <button
        v-if="earlier.length"
        type="button"
        :class="HR_LINK.blue"
        class="w-fit px-1"
        :aria-expanded="showEarlier"
        data-test="tables-earlier"
        @click="showEarlier = !showEarlier"
    >
        {{
            showEarlier
                ? 'Hide earlier tables'
                : `Show earlier tables (${earlier.length})`
        }}
    </button>

    <HrFormDialog
        :open="open !== null"
        :title="mtd ? 'PCB (MTD) schedule' : 'Statutory table'"
        :hero="{
            label: table?.category ?? 'Income tax deduction',
            value: table?.schemeLabel ?? (mtd ? `PCB (MTD) ${mtd.year}` : ''),
            detail: table ? `From ${day(table.effectiveFrom)}` : undefined,
        }"
        :width="mtd ? 'sm:max-w-[760px]' : 'sm:max-w-[640px]'"
        data-test="table-detail"
        @update:open="(v: boolean) => !v && (open = null)"
    >
        <PolicyFacts
            v-if="open"
            :facts="[
                { label: 'Status', value: words(open.row) },
                {
                    label: 'Rounding',
                    value: table?.roundingLabel ?? mtd?.rounding ?? '',
                },
                ...(mtd
                    ? [
                          {
                              label: 'Nothing deducted below',
                              value: mtd.minimum,
                          },
                          ...mtd.reliefs.map((r) => ({
                              label: r.label,
                              value: r.amount,
                          })),
                      ]
                    : []),
            ]"
        />
        <PolicyTable caption="Bands" stack :heads="heads">
            <tr v-for="(band, i) in bands" :key="i">
                <td
                    v-for="(cell, c) in band"
                    :key="c"
                    :data-label="heads[c]"
                    class="text-left! tabular-nums"
                >
                    {{ cell }}
                </td>
            </tr>
        </PolicyTable>
        <p class="text-[12.5px] text-muted-foreground">
            Source: {{ open?.row.sourceNote }}<br />{{ history }}
        </p>
        <p
            v-if="
                open?.row.status === 'entered' &&
                !open.row.canDecide &&
                open.row.decideRefusal
            "
            class="text-[13px] font-medium"
        >
            {{ open.row.decideRefusal }}
        </p>
        <template
            v-if="open?.row.status === 'entered' && open.row.canWithdraw"
            #more
        >
            <button
                type="button"
                :class="HR_LINK.red"
                data-test="table-withdraw"
                @click="withdraw"
            >
                Withdraw this entry
            </button>
        </template>
        <template #foot>
            <template
                v-if="open?.row.status === 'entered' && open.row.canDecide"
            >
                <Button
                    type="button"
                    variant="outline"
                    class="text-destructive hover:text-destructive"
                    data-test="table-reject"
                    @click="decide('reject')"
                    >Reject</Button
                >
                <Button
                    type="button"
                    data-test="table-check"
                    @click="decide('check')"
                    >Mark as checked</Button
                >
            </template>
            <Button v-else type="button" variant="outline" @click="open = null"
                >Close</Button
            >
        </template>
    </HrFormDialog>
</template>
