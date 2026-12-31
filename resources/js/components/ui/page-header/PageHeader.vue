<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, inject } from 'vue';

const props = defineProps<{
    title: string;
    description?: string;
    eyebrow?: string;
    // Owner, 21 Dec 2026: pages with their own branch dropdown (Inventory) leave out the branch line.
    hideBranch?: boolean;
}>();

// Clean Look: with no top bar, the active branch always shows under the page title (a wrong-branch action is a safety risk).
const page = usePage();
const branchName = computed(
    () => page.props.branchContext?.active?.name ?? null,
);
// The branch already has its own marked subline; keep other plain descriptions.
const description = computed(() =>
    props.description === branchName.value ? undefined : props.description,
);
// A description that already names the branch (for example "Fri 27 Nov 2026 · Puchong") shows it once: no separate subline.
const showBranchLine = computed(
    () =>
        branchName.value !== null &&
        !props.hideBranch &&
        !(
            props.description !== branchName.value &&
            props.description?.includes(branchName.value)
        ),
);
// The Settings top already shows the title and the tabs.
const top = inject('settings-top', null);
</script>

<template>
    <Teleport v-if="top" defer to="#settings-actions"
        ><slot name="actions"
    /></Teleport>
    <header v-else class="flex flex-wrap items-start justify-between gap-4">
        <!-- Page review (owner, 7 Dec 2026), back button design C: the round back button sits on the title line. -->
        <div class="flex min-w-0 items-start gap-3">
            <slot name="back" />
            <div class="min-w-0 space-y-1">
            <p
                v-if="eyebrow"
                class="text-[12.5px] font-medium text-muted-foreground"
            >
                {{ eyebrow }}
            </p>
            <!-- UX-15: an optional badge (for example a status) sits beside the title. -->
            <div
                v-if="$slots['title-extra']"
                class="flex flex-wrap items-center gap-2"
            >
                <h1
                    class="text-[26px] font-semibold tracking-[-0.02em] text-foreground lg:text-[30px]"
                >
                    {{ title }}
                </h1>
                <slot name="title-extra" />
            </div>
            <h1
                v-else
                class="text-[26px] font-semibold tracking-[-0.02em] text-foreground lg:text-[30px]"
            >
                {{ title }}
            </h1>
            <!-- UX-15: the description slot is for a line that needs markup; plain text uses the prop. -->
            <p
                v-if="description || $slots.description"
                class="text-[13px] text-muted-foreground"
            >
                <slot name="description">{{ description }}</slot>
            </p>
            <p
                v-if="showBranchLine"
                class="text-[12.5px] text-muted-foreground"
                data-test="page-branch"
            >
                {{ branchName }}
            </p>
            </div>
        </div>
        <div v-if="$slots.actions" class="kp-control-group">
            <slot name="actions" />
        </div>
    </header>
</template>
