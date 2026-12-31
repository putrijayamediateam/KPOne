<script setup lang="ts">
// Rebuild page 7 (owner, 22 Dec 2026): the prototype's Patients header. Title, the branch box, the Front desk pills
// (Registration board, Check-in requests, Follow-ups due, Patients, Fridge log) and the underline tabs Patient directory and
// Merge requests. Each pill and tab shows only to people the server lets open it.
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { OperationalSelect } from '@/components/ui/select';

const props = defineProps<{
    active: 'dir' | 'merge';
    frameCounts?: {
        today: number | null;
        onlineCheckIn: number | null;
        followUps?: number | null;
    } | null;
    canSeeMergeRequests?: boolean;
}>();

const page = usePage();
const permissions = computed(
    () =>
        (page.props.auth as { permissions?: string[] } | undefined)
            ?.permissions ?? [],
);
const branchName = computed(
    () =>
        (page.props.branchContext as { active?: { name?: string } } | undefined)
            ?.active?.name ?? '',
);
const pills = computed(() =>
    [
        {
            label: 'Registration board',
            href: '/registration',
            count: props.frameCounts?.today ?? null,
            show: permissions.value.includes('visits.view.branch'),
        },
        {
            label: 'Check-in requests',
            href: '/registration?tab=qr-intake',
            count: props.frameCounts?.onlineCheckIn ?? null,
            show: permissions.value.includes('public_intakes.review.branch'),
        },
        {
            label: 'Follow-ups due',
            href: '/follow-ups',
            count: props.frameCounts?.followUps ?? null,
            show: permissions.value.includes('visits.create.branch'),
        },
        { label: 'Patients', href: '/patients', count: null, show: true },
        {
            label: 'Fridge log',
            href: '/fridge-log',
            count: page.props.fridgeLog?.due ?? null,
            show: !!page.props.fridgeLog,
        },
    ].filter((pill) => pill.show),
);
const tabs = computed(() => [
    { value: 'dir', label: 'Patient directory', href: '/patients' },
    ...(props.canSeeMergeRequests
        ? [
              {
                  value: 'merge',
                  label: 'Merge requests',
                  href: '/patient-merges',
              },
          ]
        : []),
]);
</script>

<template>
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1
                class="m-0 text-[26px] leading-[1.15] font-bold text-foreground"
            >
                Patients
            </h1>
            <div class="mt-0.5 text-[13px] text-[#6e6e73] dark:text-zinc-400">
                Patient directory and merge requests
            </div>
        </div>
        <div v-if="branchName" class="w-40">
            <OperationalSelect
                label="Branch"
                trigger-class="border-0 !h-[38px] !rounded-[10px] !border-[1px] border-solid !border-[#007aff] !bg-white font-bold shadow-[0_1px_4px_rgba(0,0,0,0.08)] dark:!bg-card"
                model-value="mine"
                :options="[{ value: 'mine', label: branchName }]"
            />
        </div>
    </header>
    <nav
        aria-label="Registration"
        class="flex flex-wrap gap-0.5 self-start rounded-full bg-black/[0.06] p-1 max-sm:rounded-3xl dark:bg-white/10"
    >
        <Link
            v-for="pill in pills"
            :key="pill.label"
            :href="pill.href"
            class="flex items-center gap-2 rounded-full px-[18px] py-[9px] text-[14px] font-bold max-sm:px-[11px] max-sm:text-[13px]"
            :class="
                pill.label === 'Patients'
                    ? 'bg-white text-[#1d1d1f] shadow-[0_1px_3px_rgba(0,0,0,0.12)] dark:bg-card dark:text-foreground'
                    : 'text-[#6e6e73] hover:text-[#1d1d1f] dark:text-zinc-400 dark:hover:text-foreground'
            "
            :aria-current="pill.label === 'Patients' ? 'page' : undefined"
            >{{ pill.label
            }}<span
                v-if="pill.count"
                class="rounded-full bg-[#006ae0] px-2 py-px text-xs text-white tabular-nums"
                >{{ pill.count }}</span
            ></Link
        >
    </nav>
    <nav
        aria-label="Patients"
        class="flex flex-wrap gap-[18px] border-b border-black/10 dark:border-white/10"
    >
        <Link
            v-for="tab in tabs"
            :key="tab.value"
            :href="tab.href"
            class="-mb-px border-b-2 px-0.5 pt-1.5 pb-[9px] text-[13px] font-semibold"
            :class="
                active === tab.value
                    ? 'border-[#006ae0] text-[#1d1d1f] dark:text-foreground'
                    : 'border-transparent text-[#6e6e73] dark:text-zinc-400'
            "
            :aria-current="active === tab.value ? 'page' : undefined"
            >{{ tab.label }}</Link
        >
    </nav>
</template>
