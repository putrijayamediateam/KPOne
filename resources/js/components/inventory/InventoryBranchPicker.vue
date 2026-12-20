<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { ChevronDown, Lock } from '@lucide/vue';
import { computed } from 'vue';

/**
 * Owner, 21 Dec 2026 (prototype): the "All branches" dropdown sits above the tabs on every inventory page. A page that
 * reads ?branch= gets it in its address; a page that works on the active branch switches the active branch.
 */
const props = defineProps<{
    // Left out: the person's branches from the shared branch context, and choosing one switches the active branch.
    options?: { value: string; label: string }[];
    value?: string;
    locked?: boolean;
    // 'query': ?branch=<value> on this page's address. 'context': switch the active branch (branch-context).
    mode?: 'query' | 'context';
    keep?: Record<string, string | number | null | undefined>;
}>();

type BranchContext = {
    active: { id: number; name: string } | null;
    available: { id: number; name: string }[];
    canSwitch: boolean;
} | null;
const context = computed(
    () => (usePage().props as { branchContext?: BranchContext }).branchContext,
);
const byContext = computed(() => !props.options);
const list = computed(
    () =>
        props.options ??
        (context.value?.available ?? []).map((b) => ({
            value: String(b.id),
            label: b.name,
        })),
);
const current = computed(
    () => props.value ?? String(context.value?.active?.id ?? ''),
);
const isLocked = computed(
    () =>
        props.locked ||
        list.value.length < 2 ||
        (byContext.value && !context.value?.canSwitch),
);

function choose(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;

    if (props.mode === 'context' || byContext.value) {
        router.post(
            '/branch-context',
            {
                branch_id: value,
                return_to: window.location.pathname + window.location.search,
            },
            { preserveScroll: true },
        );

        return;
    }

    router.get(
        window.location.pathname,
        { ...(props.keep ?? {}), branch: value },
        { preserveScroll: true, preserveState: false },
    );
}
</script>

<template>
    <label class="flex w-fit items-center gap-2">
        <span class="sr-only">Branch</span>
        <span class="relative inline-flex">
            <select
                :value="current"
                :disabled="isLocked"
                class="h-10 min-w-[190px] cursor-pointer appearance-none rounded-full border border-primary/35 bg-card pr-10 pl-4 text-[14px] font-semibold shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,122,255,0.12)] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-default disabled:border-border disabled:bg-muted disabled:shadow-none"
                aria-label="Branch"
                data-testid="inventory-branch-picker"
                @change="choose"
            >
                <option
                    v-for="option in list"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>
            <Lock
                v-if="isLocked"
                class="pointer-events-none absolute top-1/2 right-3.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <ChevronDown
                v-else
                class="pointer-events-none absolute top-1/2 right-3.5 size-3.5 -translate-y-1/2 text-primary"
                stroke-width="3"
                aria-hidden="true"
            />
        </span>
        <span v-if="isLocked" class="text-xs text-muted-foreground"
            >Your branch only</span
        >
    </label>
</template>
