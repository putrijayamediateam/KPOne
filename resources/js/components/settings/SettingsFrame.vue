<script setup lang="ts">
// Rebuild page 12 (owner, 22 Dec 2026): the prototype's Settings header. Title, the branch box, the Settings pills
// (Clinic settings, Money setup, Check-in QR links) and the Clinic settings underline tabs. A pill shows only when the
// side menu gives this person that Settings menu, so it follows the same server permissions.
import { Link, usePage } from '@inertiajs/vue3';
import { computed, inject } from 'vue';
import ClinicSettingsTabs from '@/components/settings/ClinicSettingsTabs.vue';
import { OperationalSelect } from '@/components/ui/select';
import type { ShellArea } from '@/lib/shellMenu';

type TabKey =
    | 'business'
    | 'registration'
    | 'consultation'
    | 'phrases'
    | 'options'
    | 'triage'
    | 'suggestions'
    | 'mc'
    | 'dispensary'
    | 'display';

// Display settings is per branch: it passes its branches and listens for a change of branch.
const props = defineProps<{
    current: TabKey;
    branches?: Array<{ id: number; name: string }>;
    branchId?: number;
}>();
const emit = defineEmits<{ branch: [id: string] }>();

const page = usePage();
const branchName = computed(
    () =>
        (page.props.branchContext as { active?: { name?: string } } | undefined)
            ?.active?.name ?? '',
);
const pills = computed(() => {
    const settings = (
        (page.props.workspace as { shellMenu?: ShellArea[] } | undefined)
            ?.shellMenu ?? []
    ).find((area) => area.key === 'settings');

    return (settings?.sections ?? []).filter((section) =>
        ['Clinic settings', 'Money setup', 'Check-in QR links'].includes(
            section.title,
        ),
    );
});
// The Settings top already shows the title and the tabs.
const top = inject('settings-top', null);
</script>

<template>
    <Teleport v-if="top && props.branches?.length" defer to="#settings-actions">
        <div class="w-44">
            <OperationalSelect
                label="Branch"
                :model-value="String(props.branchId)"
                :options="
                    props.branches.map((item) => ({
                        value: String(item.id),
                        label: item.name,
                    }))
                "
                @update:model-value="emit('branch', String($event))"
            />
        </div>
    </Teleport>
    <header
        v-if="!top"
        class="flex flex-wrap items-center justify-between gap-3"
    >
        <div>
            <h1
                class="m-0 text-[26px] leading-[1.15] font-bold text-foreground"
            >
                Clinic settings
            </h1>
            <div class="mt-0.5 text-[13px] text-[#6e6e73] dark:text-zinc-400">
                Business details, registration, consultation, documents,
                dispensary and waiting-room TV
            </div>
        </div>
        <div v-if="props.branches?.length" class="w-40">
            <OperationalSelect
                label="Branch"
                trigger-class="border-0 !h-[38px] !rounded-[10px] !border-[1px] border-solid !border-[#007aff] !bg-white font-bold shadow-[0_1px_4px_rgba(0,0,0,0.08)] dark:!bg-card"
                :model-value="String(props.branchId)"
                :options="
                    props.branches.map((item) => ({
                        value: String(item.id),
                        label: item.name,
                    }))
                "
                @update:model-value="emit('branch', String($event))"
            />
        </div>
        <div v-else-if="branchName" class="w-40">
            <OperationalSelect
                label="Branch"
                trigger-class="border-0 !h-[38px] !rounded-[10px] !border-[1px] border-solid !border-[#007aff] !bg-white font-bold shadow-[0_1px_4px_rgba(0,0,0,0.08)] dark:!bg-card"
                model-value="mine"
                :options="[{ value: 'mine', label: branchName }]"
            />
        </div>
    </header>
    <nav
        v-if="!top && pills.length > 1"
        aria-label="Settings"
        class="flex flex-wrap gap-0.5 self-start rounded-full bg-black/[0.06] p-1 dark:bg-white/10"
        data-testid="settings-pills"
    >
        <Link
            v-for="pill in pills"
            :key="pill.title"
            :href="pill.href"
            class="flex items-center gap-2 rounded-full px-[18px] py-[9px] text-[14px] font-bold"
            :class="
                pill.title === 'Clinic settings'
                    ? 'bg-white text-[#1d1d1f] shadow-[0_1px_3px_rgba(0,0,0,0.12)] dark:bg-card dark:text-foreground'
                    : 'text-[#6e6e73] hover:text-[#1d1d1f] dark:text-zinc-400 dark:hover:text-foreground'
            "
            :aria-current="
                pill.title === 'Clinic settings' ? 'page' : undefined
            "
            >{{ pill.title }}</Link
        >
    </nav>
    <ClinicSettingsTabs :current="current" variant="underline" />
</template>
