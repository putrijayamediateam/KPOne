<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Building2 } from '@lucide/vue';
import { computed } from 'vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

// text: the branch as a plain line under KPJaya, at the top of the side panel (owner, 29 Dec 2026).
defineProps<{ overlayOwner?: string; text?: boolean }>();

const page = usePage();
const context = computed(() => page.props.branchContext);

const changeBranch = (value: unknown) => {
    const branchId = Number(value);

    if (branchId) {
        router.post(
            '/branch-context',
            { branch_id: branchId, return_to: page.url },
            { preserveScroll: true },
        );
    }
};
</script>

<template>
    <Select
        v-if="context?.active && context.canSwitch"
        :model-value="String(context.active.id)"
        @update:model-value="changeBranch"
    >
        <SelectTrigger
            class="w-auto border-0 shadow-none focus-visible:border-transparent focus-visible:ring-2 focus-visible:ring-ring/35"
            :class="
                text
                    ? '-ml-1.5 !h-5 !min-h-0 max-w-full gap-1 rounded-md bg-transparent px-1.5 !py-0 text-[12.5px] font-medium text-muted-foreground hover:bg-foreground/[0.05]'
                    : 'h-9 max-w-44 gap-2 bg-muted/60 px-2.5 text-xs font-normal hover:bg-muted'
            "
            aria-label="Active branch"
        >
            <Building2
                v-if="!text"
                class="size-3.5 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
            <SelectValue class="truncate" />
        </SelectTrigger>
        <SelectContent
            :data-shell-overlay="overlayOwner"
            align="end"
            class="rounded-xl border-border/70 p-1.5 shadow-xl shadow-black/5"
        >
            <SelectItem
                v-for="branch in context.available"
                :key="branch.id"
                :value="String(branch.id)"
                class="min-h-8 rounded-lg px-2.5 text-[13px] data-[state=checked]:bg-brand/10 data-[state=checked]:text-brand-strong"
            >
                {{ branch.name }}
            </SelectItem>
        </SelectContent>
    </Select>
    <span
        v-else-if="context?.active && text"
        class="block truncate text-[12.5px] font-medium text-muted-foreground"
        aria-label="Active branch"
        >{{ context.active.name }}</span
    >
    <div
        v-else-if="context?.active"
        class="flex h-9 max-w-44 items-center gap-2 rounded-lg bg-muted/60 px-2.5 text-xs text-foreground"
        aria-label="Active branch"
    >
        <Building2
            class="size-3.5 shrink-0 text-muted-foreground"
            aria-hidden="true"
        />
        <span class="truncate">{{ context.active.name }}</span>
    </div>
</template>
