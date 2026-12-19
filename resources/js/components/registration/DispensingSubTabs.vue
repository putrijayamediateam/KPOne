<script setup lang="ts">
// Clinic operation build (owner, 20 Dec 2026, from the prototype): the Dispensary board left the Consultation menu; the
// Registration board's Dispensing tab is the one place for it, with two pills: the cases to prepare (the board's own
// Dispensing list) and the medicine returns waiting for a check (the Returns to check page, now reached from here).
import { Link } from '@inertiajs/vue3';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

defineProps<{ current: 'prepare' | 'returns'; prepareCount?: number | null }>();
</script>

<template>
    <nav
        aria-label="Dispensing"
        class="relative inline-flex w-fit gap-0.5 rounded-full bg-muted p-[3px]"
        data-testid="dispensing-sub-tabs"
    >
        <SlidingPill />
        <Link
            href="/registration?tab=dispensary"
            :aria-current="current === 'prepare' ? 'page' : undefined"
            class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-3.5 text-[13px] font-semibold lg:min-h-8"
            :class="
                current === 'prepare'
                    ? 'text-foreground'
                    : 'text-muted-foreground hover:text-foreground'
            "
            >To prepare<span
                v-if="prepareCount != null"
                class="rounded-full px-1.5 text-xs tabular-nums"
                :class="
                    current === 'prepare'
                        ? 'bg-primary text-primary-foreground'
                        : 'bg-foreground/10'
                "
                >{{ prepareCount }}</span
            ></Link
        >
        <Link
            href="/dispensary/returns-to-check"
            :aria-current="current === 'returns' ? 'page' : undefined"
            class="inline-flex min-h-11 items-center rounded-full px-3.5 text-[13px] font-semibold lg:min-h-8"
            :class="
                current === 'returns'
                    ? 'text-foreground'
                    : 'text-muted-foreground hover:text-foreground'
            "
            >Returns to check</Link
        >
    </nav>
</template>
