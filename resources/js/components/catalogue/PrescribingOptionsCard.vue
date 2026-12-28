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
        class="grid min-w-0 grid-cols-1 gap-2 rounded-[18px] bg-card p-3.5 shadow-card ring-1 ring-foreground/[0.04]"
        aria-label="Prescribing options"
        data-testid="prescribing-options-card"
    >
        <div class="flex items-start justify-between gap-2">
            <div>
                <h2 class="text-base font-bold">Prescribing options</h2>
                <p class="text-xs text-muted-foreground">
                    The lists doctors pick from on the treatment plan and that
                    print on the drug label.
                </p>
            </div>
            <Link
                :href="`/inventory-services-settings/medicine-details?type=${lists[0]?.type ?? 'frequency'}`"
                class="inline-flex min-h-11 shrink-0 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] lg:min-h-0"
                >+ Add new</Link
            >
        </div>
        <ul class="flex flex-wrap gap-1">
            <li v-for="list in lists" :key="list.type" class="min-w-0">
                <Link
                    :href="`/inventory-services-settings/medicine-details?type=${list.type}`"
                    class="inline-flex min-h-11 max-w-full items-center gap-1 rounded-full bg-muted px-2.5 text-xs hover:bg-muted/70 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-6"
                    ><span class="font-semibold">{{ list.label }}</span
                    ><span class="truncate text-muted-foreground"
                        >· {{ list.options.join(', ') || 'None yet'
                        }}{{ list.more ? ` and ${list.more} more` : '' }}</span
                    ></Link
                >
            </li>
        </ul>
    </section>
</template>
