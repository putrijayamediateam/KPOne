<script setup lang="ts">
// HR-5b rules (HR-PLAN 12.3 rule 7), shown under Minimum staffing to Director and HR Manager. KPJaya ships no number:
// the form only suggests values, and nothing counts until a manager saves. Every save is a new version.
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyRows from '@/components/hr/policies/PolicyRows.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ErrorState } from '@/components/ui/state';

export type ComplianceSettings = {
    suggested: {
        min_resident_doctors: number;
        max_days_in_row: number;
        min_rest_hours: number;
        max_week_hours: number;
    };
    coverage: {
        version: number;
        hours: Record<string, { open: string; close: string }>;
        minDoctors: number | null;
    };
    workHours: {
        version: number;
        maxDaysInRow: number | null;
        minRestHours: number | null;
        maxWeekHours: number | null;
    };
};

const props = defineProps<{
    settings: ComplianceSettings;
    branch: { id: number; name: string };
    week: string;
}>();

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const days = [
    [1, 'Monday'],
    [2, 'Tuesday'],
    [3, 'Wednesday'],
    [4, 'Thursday'],
    [5, 'Friday'],
    [6, 'Saturday'],
    [7, 'Sunday'],
] as const;

const cover = reactive({
    hours: {} as Record<number, { open: string; close: string }>,
    min: '' as string | number,
    processing: false,
    key: '',
});
const work = reactive({
    days: '' as string | number,
    rest: '' as string | number,
    week: '' as string | number,
    processing: false,
    key: '',
});
const fill = (s: ComplianceSettings) => {
    cover.hours = Object.fromEntries(
        days.map(([d]) => [
            d,
            {
                open: s.coverage.hours[d]?.open ?? '',
                close: s.coverage.hours[d]?.close ?? '',
            },
        ]),
    );
    cover.min =
        s.coverage.version === 0
            ? s.suggested.min_resident_doctors
            : (s.coverage.minDoctors ?? 0);
    cover.key = crypto.randomUUID();
    const w = s.workHours;
    work.days =
        w.version === 0 ? s.suggested.max_days_in_row : (w.maxDaysInRow ?? '');
    work.rest =
        w.version === 0 ? s.suggested.min_rest_hours : (w.minRestHours ?? '');
    work.week =
        w.version === 0 ? s.suggested.max_week_hours : (w.maxWeekHours ?? '');
    work.key = crypto.randomUUID();
};
watch(() => props.settings, fill, { immediate: true, deep: true });

// The cards show what is saved; a pop-up starts from it each time.
const open = ref<'cover' | 'work' | null>(null);
const edit = (part: 'cover' | 'work') => {
    fill(props.settings);
    open.value = part;
};
const versionLine = (version: number) =>
    version === 0 ? 'Not set yet.' : `Version ${version} in force.`;
const clock = (time: string) =>
    new Date(`2000-01-01T${time}`).toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
    });
const coverRows = computed(() => {
    const { hours, minDoctors, version } = props.settings.coverage;

    return version === 0
        ? []
        : [
              ...days.map(([day, label]) => ({
                  label,
                  value: hours[day]?.open
                      ? `${clock(hours[day].open)} to ${clock(hours[day].close)}`
                      : 'Closed',
              })),
              {
                  label: 'Resident doctors on duty, at least',
                  value: minDoctors || 'Off',
              },
          ];
});
const workRows = computed(() => {
    const w = props.settings.workHours;

    return w.version === 0
        ? []
        : [
              { label: 'Most days in a row', value: w.maxDaysInRow ?? 'Off' },
              {
                  label: 'Least rest between shifts (hours)',
                  value: w.minRestHours ?? 'Off',
              },
              {
                  label: 'Most planned hours a week',
                  value: w.maxWeekHours ?? 'Off',
              },
          ];
});

const saveCover = () => {
    cover.processing = true;
    router.put(
        '/hr/roster/compliance/coverage',
        {
            branch_id: props.branch.id,
            week: props.week,
            hours: cover.hours,
            min_resident_doctors: cover.min,
            expected_version: props.settings.coverage.version,
            idempotency_key: cover.key,
        },
        {
            preserveScroll: true,
            onSuccess: () => (open.value = null),
            onFinish: () => (cover.processing = false),
        },
    );
};
const saveWork = () => {
    work.processing = true;
    router.put(
        '/hr/roster/compliance/work-hours',
        {
            branch_id: props.branch.id,
            week: props.week,
            max_days_in_row: work.days,
            min_rest_hours: work.rest,
            max_week_hours: work.week,
            expected_version: props.settings.workHours.version,
            idempotency_key: work.key,
        },
        {
            preserveScroll: true,
            onSuccess: () => (open.value = null),
            onFinish: () => (work.processing = false),
        },
    );
};
</script>

<template>
    <PolicyCard
        title="Compliance rules"
        sub="Warnings on the planner only; they never stop saving, sending or approving a roster. KPJaya ships no number: the form suggests values, and nothing counts until you save. Confirm the limits with your HR adviser."
        data-test="compliance-rules"
    >
        <ErrorState
            v-if="errors.compliance && !open"
            :message="errors.compliance"
        />
    </PolicyCard>
    <div class="grid items-start gap-4 lg:grid-cols-2">
        <PolicyCard
            :title="`Opening hours and doctor cover · ${branch.name}`"
            :sub="`${versionLine(settings.coverage.version)} Leave both times empty for a closed day. A gap of 15 minutes or more is shown.`"
        >
            <template #actions
                ><Button
                    variant="outline"
                    class="min-h-11 sm:min-h-9"
                    aria-label="Change opening hours and doctor cover"
                    @click="edit('cover')"
                    >Change</Button
                ></template
            >
            <PolicyRows :rows="coverRows" />
        </PolicyCard>
        <PolicyCard
            title="Work-hour limits · all branches"
            :sub="`${versionLine(settings.workHours.version)} Counted across every branch; approved leave counts as a day off. Leave a box empty to turn that warning off.`"
        >
            <template #actions
                ><Button
                    variant="outline"
                    class="min-h-11 sm:min-h-9"
                    aria-label="Change work-hour limits"
                    @click="edit('work')"
                    >Change</Button
                ></template
            >
            <PolicyRows :rows="workRows" />
        </PolicyCard>
    </div>
    <HrFormDialog
        :open="open === 'cover'"
        title="Change opening hours and doctor cover"
        :hero="{
            label: 'Branch',
            value: branch.name,
            detail: 'Opening hours and doctor cover',
        }"
        width="sm:max-w-[560px]"
        @update:open="(v) => !v && (open = null)"
    >
        <ErrorState v-if="errors.compliance" :message="errors.compliance" />
        <form
            id="coverage-form"
            class="flex flex-col gap-3"
            data-test="coverage-form"
            @submit.prevent="saveCover"
        >
            <p class="text-xs text-muted-foreground">
                Leave both times empty for a closed day.
            </p>
            <div
                class="grid grid-cols-2 gap-2 text-xs text-muted-foreground sm:grid-cols-[7.5rem_1fr_1fr]"
                aria-hidden="true"
            >
                <span class="hidden sm:block">Day</span>
                <span>Opens</span>
                <span>Closes</span>
            </div>
            <div
                v-for="[d, label] in days"
                :key="d"
                class="grid grid-cols-2 items-center gap-2 sm:grid-cols-[7.5rem_1fr_1fr]"
            >
                <span
                    class="col-span-2 text-sm font-medium sm:col-span-1 sm:font-normal"
                    >{{ label }}</span
                >
                <Input
                    v-model="cover.hours[d].open"
                    type="time"
                    class="max-lg:h-11"
                    :aria-label="`${label} opens`"
                    :aria-invalid="errors[`hours.${d}`] ? 'true' : undefined"
                />
                <Input
                    v-model="cover.hours[d].close"
                    type="time"
                    class="max-lg:h-11"
                    :aria-label="`${label} closes`"
                    :aria-invalid="errors[`hours.${d}`] ? 'true' : undefined"
                />
                <InputError
                    v-if="errors[`hours.${d}`]"
                    class="col-span-2 sm:col-span-3"
                    :message="errors[`hours.${d}`]"
                />
            </div>
            <div class="grid gap-1.5">
                <Label for="coverage-min"
                    >Resident doctors on duty, at least *</Label
                >
                <Input
                    id="coverage-min"
                    v-model="cover.min"
                    type="number"
                    min="0"
                    max="20"
                    inputmode="numeric"
                    class="w-28 max-lg:h-11"
                />
                <p class="text-xs text-muted-foreground">
                    0 turns this warning off.
                </p>
                <InputError :message="errors.min_resident_doctors" />
            </div>
        </form>
        <template #foot>
            <Button type="button" variant="outline" @click="open = null"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="coverage-form"
                :disabled="cover.processing"
                data-test="coverage-save"
                >{{
                    cover.processing ? 'Saving…' : 'Save doctor cover'
                }}</Button
            >
        </template>
    </HrFormDialog>
    <HrFormDialog
        :open="open === 'work'"
        title="Change work-hour limits"
        :hero="{
            label: 'Work-hour limits',
            value: 'All branches',
            detail: 'Approved leave counts as a day off',
        }"
        width="sm:max-w-[480px]"
        @update:open="(v) => !v && (open = null)"
    >
        <ErrorState v-if="errors.compliance" :message="errors.compliance" />
        <form
            id="work-hours-form"
            class="flex flex-col gap-3"
            data-test="work-hours-form"
            @submit.prevent="saveWork"
        >
            <p class="text-xs text-muted-foreground">
                Leave a box empty to turn that warning off.
            </p>
            <div class="grid gap-1.5">
                <Label for="work-days">Most days in a row</Label>
                <Input
                    id="work-days"
                    v-model="work.days"
                    type="number"
                    min="1"
                    max="13"
                    inputmode="numeric"
                    class="max-lg:h-11"
                />
                <InputError :message="errors.max_days_in_row" />
            </div>
            <div class="grid gap-1.5">
                <Label for="work-rest">Least rest between shifts (hours)</Label>
                <Input
                    id="work-rest"
                    v-model="work.rest"
                    type="number"
                    min="1"
                    max="24"
                    inputmode="numeric"
                    class="max-lg:h-11"
                />
                <InputError :message="errors.min_rest_hours" />
            </div>
            <div class="grid gap-1.5">
                <Label for="work-week">Most planned hours a week</Label>
                <Input
                    id="work-week"
                    v-model="work.week"
                    type="number"
                    min="1"
                    max="100"
                    inputmode="numeric"
                    class="max-lg:h-11"
                />
                <InputError :message="errors.max_week_hours" />
            </div>
        </form>
        <template #foot>
            <Button type="button" variant="outline" @click="open = null"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="work-hours-form"
                :disabled="work.processing"
                data-test="work-hours-save"
                >{{
                    work.processing ? 'Saving…' : 'Save work-hour limits'
                }}</Button
            >
        </template>
    </HrFormDialog>
</template>
