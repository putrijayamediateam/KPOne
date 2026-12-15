<script setup lang="ts">
import { AlertTriangle as TriangleAlert } from '@lucide/vue';
import type { PanelMedicineWarning } from '@/composables/usePanelMedicineWarnings';

/**
 * PNL-MED-3 (owner, 15 Dec 2026; design C picked 16 Dec): Panel medicine warnings. They never block. `row` shows a small
 * chip with the row's warnings in its tooltip; `summary` shows them all in a dark island.
 */
const props = defineProps<{
    warnings: PanelMedicineWarning[];
    place: 'row' | 'summary';
}>();
</script>

<template>
    <template v-if="props.warnings.length > 0">
        <span
            v-if="props.place === 'row'"
            class="ml-1 inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-900 dark:bg-amber-950/50 dark:text-amber-200"
            :title="props.warnings.map((w) => w.text).join('\n')"
            data-testid="panel-medicine-row-chip"
        >
            <TriangleAlert class="size-3" aria-hidden="true" />
            Panel {{ props.warnings.length }}
        </span>
        <div
            v-else
            class="rounded-[26px] bg-[#1c1c1e] px-5 py-4 text-sm text-white ring-1 ring-white/10 dark:bg-[#2c2c2e]"
            role="status"
            data-testid="panel-medicine-island"
        >
            <p class="flex items-center justify-between gap-3">
                <span class="font-semibold">Panel medicine check</span>
                <span
                    class="rounded-full bg-amber-400 px-2.5 py-0.5 text-xs font-bold text-[#1c1c1e]"
                    >{{ props.warnings.length }}
                    {{
                        props.warnings.length === 1 ? 'warning' : 'warnings'
                    }}</span
                >
            </p>
            <ul class="mt-2 space-y-1.5">
                <li
                    v-for="w in props.warnings"
                    :key="w.key + w.rule"
                    class="flex gap-2 text-white/90"
                >
                    <span
                        class="mt-1.5 size-1.5 shrink-0 rounded-full bg-amber-400"
                        aria-hidden="true"
                    />
                    <span>{{ w.text }}</span>
                </li>
            </ul>
            <p class="mt-2 text-xs text-[#64b5ff]">
                A warning only. Nothing is blocked.
            </p>
        </div>
    </template>
</template>
