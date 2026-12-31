<script setup lang="ts">
import { computed, ref } from 'vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import { leaveAhead, leaveClash } from '@/composables/hr/useLeavePage';
import type { ApprovedRow, TeamRow } from '@/composables/hr/useLeavePage';
import { HR_CARD, HR_CHIP, HR_H2, HR_ROW, HR_TABLE } from '@/lib/hr-ui';

/**
 * Every request the person may decide, in one table (owner, 28 Dec 2026, prototype Idea 6): one button a row, everything
 * else in the request's pop-up.
 */
const props = defineProps<{
    rows: TeamRow[];
    approved: ApprovedRow[];
    today: string;
    canCover: boolean;
}>();
const emit = defineEmits<{
    open: [row: TeamRow];
    approve: [row: TeamRow];
    cover: [row: TeamRow];
}>();

type Shown = 'pending' | 'approved' | 'rejected' | 'all';
const shown = ref<Shown>('pending');
const of = (status: Shown) =>
    props.rows.filter((r) => status === 'all' || r.status === status);
const tabs = computed(() =>
    (
        [
            ['pending', 'Waiting'],
            ['approved', 'Approved'],
            ['rejected', 'Rejected'],
            ['all', 'All'],
        ] as [Shown, string][]
    ).map(([value, label]) => ({
        value,
        label,
        count: of(value).length,
        due: value === 'pending',
    })),
);
const list = computed(() => of(shown.value));
const empty = {
    pending: [
        'Nothing waiting for you.',
        'Requests you can decide appear here. Your own requests go to someone else.',
    ],
    approved: ['No approved leave in the last 30 days or ahead.', ''],
    rejected: ['No request was rejected in the last 30 days.', ''],
    all: ['No leave requests yet.', ''],
} as const;
const chip = (r: TeamRow) => {
    if (r.status !== 'pending') {
        return {
            text: r.status === 'approved' ? 'Approved' : 'Rejected',
            look: r.status === 'approved' ? HR_CHIP.green : HR_CHIP.grey,
        };
    }

    // The first thing to check, in a few words; the pop-up has it in full.
    const checks = [
        leaveClash(r, props.approved),
        ...('warnings' in r ? r.warnings : []).map((w) => w.split(/[.:]/)[0]),
    ].filter(Boolean);
    const more = checks.length > 1 ? ` +${checks.length - 1}` : '';

    return {
        text: checks.length ? checks[0] + more : 'Waiting',
        look: HR_CHIP.amber,
    };
};
</script>

<template>
    <section
        :class="HR_CARD"
        class="flex flex-col gap-3 p-[18px]"
        aria-labelledby="requests-title"
        data-test="leave-requests"
    >
        <div>
            <h2 id="requests-title" :class="HR_H2">Leave requests</h2>
            <p class="text-[12.5px] text-muted-foreground">
                Select a row to view the balance, the roster on those days and
                who else is away.
            </p>
        </div>
        <PolicyTabs
            v-model="shown"
            :options="tabs"
            label="Show requests"
            remember="hr-leave-requests"
        />
        <EmptyState
            v-if="list.length === 0"
            :title="empty[shown][0]"
            :description="empty[shown][1]"
        />
        <OperationalTable
            v-else
            label="Leave requests"
            :columns="shown === 'pending' || shown === 'all' ? 6 : 5"
            fit
            min-width="820px"
            :class="HR_TABLE"
        >
            <template #head>
                <tr>
                    <th scope="col">Staff</th>
                    <th scope="col">Leave</th>
                    <th scope="col">Dates</th>
                    <th
                        v-if="shown === 'pending' || shown === 'all'"
                        scope="col"
                    >
                        Left after this
                    </th>
                    <th scope="col">Status</th>
                    <th scope="col"><span class="sr-only">Action</span></th>
                </tr>
            </template>
            <template #body>
                <tr
                    v-for="r in list"
                    :key="r.publicId"
                    class="cursor-pointer"
                    data-test="leave-request-row"
                    @click="emit('open', r)"
                >
                    <td>
                        <button
                            type="button"
                            class="cursor-pointer text-left font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            @click.stop="emit('open', r)"
                        >
                            {{ r.person }}
                        </button>
                        <span
                            class="block text-[12.5px] text-muted-foreground"
                            >{{ r.role }}</span
                        >
                    </td>
                    <td>{{ r.type }}</td>
                    <td>
                        <span class="block">{{ r.dates }}</span>
                        <span class="block text-[12.5px] text-muted-foreground"
                            >{{ r.days }}
                            {{ r.days === '1' ? 'day' : 'days' }}</span
                        >
                    </td>
                    <td
                        v-if="shown === 'pending' || shown === 'all'"
                        class="tabular-nums"
                    >
                        {{ ('leftAfter' in r && r.leftAfter) || '—' }}
                    </td>
                    <td>
                        <span
                            :class="chip(r).look"
                            class="!whitespace-normal"
                            >{{ chip(r).text }}</span
                        >
                    </td>
                    <td class="text-right">
                        <Button
                            v-if="r.status === 'pending'"
                            :class="HR_ROW"
                            @click.stop="emit('approve', r)"
                            >Approve<span class="sr-only">
                                {{ r.person }}, {{ r.dates }}</span
                            ></Button
                        >
                        <Button
                            v-else-if="canCover && leaveAhead(r, today)"
                            variant="outline"
                            :class="HR_ROW"
                            @click.stop="emit('cover', r)"
                            >Find cover<span class="sr-only">
                                for {{ r.person }}, {{ r.dates }}</span
                            ></Button
                        >
                    </td>
                </tr>
            </template>
        </OperationalTable>
    </section>
</template>
