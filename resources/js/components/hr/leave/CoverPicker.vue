<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import CoverDialog from '@/components/hr/roster/CoverDialog.vue';
import { Button } from '@/components/ui/button';
import type { LeaveCover, TeamRow } from '@/composables/hr/useLeavePage';

/** Who can take each approved shift of someone on leave. The roster page makes the change, so nothing is saved here. */
const props = defineProps<{
    row: TeamRow;
    cover: LeaveCover | null;
    coverError: string;
    canPost: boolean;
}>();
const open = defineModel<boolean>('open', { required: true });

const date = ref('');
const days = computed(() => props.cover?.cover ?? []);
watch(days, (d) => (date.value = d[0]?.date ?? ''), { immediate: true });
const day = computed(() => days.value.find((d) => d.date === date.value));
const branch = computed(() =>
    'rosterBranch' in props.row ? props.row.rosterBranch : '',
);
const branchParam = computed(() => `branch=${props.cover?.branchId ?? ''}`);
</script>

<template>
    <CoverDialog
        v-if="day"
        v-model:open="open"
        :day="day"
        :branch="branch"
        :post-href="
            canPost
                ? `/hr/open-shifts?tab=open&post=1&${branchParam}&date=${day.date}&role=${day.openShiftRole}&start=${day.startTime}&end=${day.endTime}&session=${day.session}&break=${day.breakMinutes}`
                : null
        "
        :roster-href="`/hr/roster?tab=planner&${branchParam}&week=${day.date}`"
    >
        <PolicyTabs
            v-if="days.length > 1"
            v-model="date"
            :options="days.map((d) => ({ value: d.date, label: d.day }))"
            label="Which day"
            remember="hr-leave-cover-day"
        />
    </CoverDialog>
    <HrFormDialog
        v-else
        v-model:open="open"
        title="Who covers this shift?"
        :hero="{ label: row.role, value: row.person, detail: row.dates }"
    >
        <p class="text-[13.5px]" role="status">
            {{
                coverError ||
                (cover
                    ? `${row.person} has no approved shift ahead in this period, so there is nothing to cover.`
                    : 'Checking the roster…')
            }}
        </p>
        <template #foot
            ><Button variant="outline" @click="open = false"
                >Close</Button
            ></template
        >
    </HrFormDialog>
</template>
