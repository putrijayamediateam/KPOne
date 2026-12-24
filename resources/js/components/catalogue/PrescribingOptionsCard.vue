<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

// Prototype parity (24 Dec 2026): the lists doctors pick from on the treatment plan, read-only here; they are kept in
// Settings › Prescribing options.
export type PrescribingOptionList = {
    type: string;
    label: string;
    options: string[];
    more: number;
};

defineProps<{ lists: PrescribingOptionList[] }>();
</script>

<template>
    <section
        class="grid gap-2 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
        aria-label="Prescribing options"
        data-testid="prescribing-options-card"
    >
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 class="text-base font-bold">Prescribing options</h2>
                <p class="text-xs text-muted-foreground">
                    The lists doctors pick from on the treatment plan and that
                    print on the drug label.
                </p>
            </div>
            <Link
                :href="`/inventory-services-settings/medicine-details?type=${lists[0]?.type ?? 'frequency'}`"
                class="inline-flex min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] lg:min-h-0"
                >+ Add new</Link
            >
        </div>
        <table class="w-full text-[13px]">
            <thead>
                <tr>
                    <th
                        class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                    >
                        List
                    </th>
                    <th
                        class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                    >
                        Options
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="list in lists"
                    :key="list.type"
                    class="[&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                >
                    <td class="px-1.5 py-2 font-semibold">
                        <Link
                            :href="`/inventory-services-settings/medicine-details?type=${list.type}`"
                            class="hover:underline"
                            >{{ list.label }}</Link
                        >
                    </td>
                    <td class="px-1.5 py-2">
                        {{ list.options.join(', ') || 'None yet' }}
                        <span v-if="list.more" class="text-muted-foreground"
                            >and {{ list.more }} more</span
                        >
                    </td>
                </tr>
            </tbody>
        </table>
    </section>
</template>
