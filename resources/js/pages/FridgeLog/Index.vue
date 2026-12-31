<script setup lang="ts">
// The vaccine fridge log as a Front desk page: the same log as before, where the floor looks for it.
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import FridgeTab from '@/components/compliance/FridgeTab.vue';
import type { FridgeTabData } from '@/components/compliance/fridgeTypes';

const props = defineProps<{
    fridge: FridgeTabData;
    canManageFridges: boolean;
    frameCounts: {
        today: number | null;
        onlineCheckIn: number | null;
        followUps: number | null;
    };
}>();
const page = usePage();
const may = (permission: string) =>
    page.props.auth.permissions.includes(permission);
const pills = computed(() =>
    [
        {
            label: 'Registration board',
            href: '/registration',
            count: props.frameCounts.today,
            show: may('visits.view.branch'),
        },
        {
            label: 'Check-in requests',
            href: '/registration?tab=qr-intake',
            count: props.frameCounts.onlineCheckIn,
            show: may('public_intakes.review.branch'),
        },
        {
            label: 'Follow-ups due',
            href: '/follow-ups',
            count: props.frameCounts.followUps,
            show: may('visits.create.branch'),
        },
        {
            label: 'Patients',
            href: '/patients',
            count: null,
            show: may('patients.search.organisation'),
        },
        {
            label: 'Fridge log',
            href: '/fridge-log',
            count: page.props.fridgeLog?.due ?? null,
            show: true,
        },
    ].filter((pill) => pill.show),
);
</script>

<template>
    <Head title="Fridge log" />
    <main
        class="flex w-full flex-1 flex-col gap-4 px-4 pt-[22px] pb-10 text-[14px] leading-[1.45] text-[#1d1d1f] sm:px-[26px] dark:text-foreground"
    >
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1
                    class="m-0 text-[26px] leading-[1.15] font-bold text-foreground"
                >
                    Fridge log
                </h1>
                <div
                    class="mt-0.5 text-[13px] text-[#6e6e73] dark:text-zinc-400"
                >
                    Vaccine fridge temperature
                </div>
            </div>
            <div id="settings-actions" class="flex items-center gap-2" />
        </header>
        <nav
            v-if="pills.length > 1"
            aria-label="Registration"
            class="flex flex-wrap gap-0.5 self-start rounded-full bg-black/[0.06] p-1 max-sm:rounded-3xl dark:bg-white/10"
        >
            <Link
                v-for="item in pills"
                :key="item.label"
                :href="item.href"
                class="flex items-center gap-2 rounded-full px-[18px] py-[9px] text-[14px] font-bold max-sm:px-[11px] max-sm:text-[13px]"
                :class="
                    item.label === 'Fridge log'
                        ? 'bg-white text-[#1d1d1f] shadow-[0_1px_3px_rgba(0,0,0,0.12)] dark:bg-card dark:text-foreground'
                        : 'text-[#6e6e73] hover:text-[#1d1d1f] dark:text-zinc-400 dark:hover:text-foreground'
                "
                :aria-current="item.label === 'Fridge log' ? 'page' : undefined"
                >{{ item.label
                }}<span
                    v-if="item.count"
                    class="rounded-full bg-[#006ae0] px-2 py-px text-xs text-white tabular-nums"
                    >{{ item.count }}</span
                ></Link
            >
        </nav>
        <FridgeTab :fridge="fridge" :set-up-hint="canManageFridges" />
    </main>
</template>
