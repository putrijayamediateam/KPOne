<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Clock3, MapPin } from '@lucide/vue';
import { computed, ref } from 'vue';
import { PageFrame } from '@/components/ui/page-frame';
import { StatusBadge } from '@/components/ui/status';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Branches', href: '/branches' }] },
});

const props = defineProps<{
    branches: Array<{
        id: number;
        code: string;
        name: string;
        timezone: string;
        isActive: boolean;
    }>;
    selectedBranchId: number | null;
}>();

// Stage 3: a list on the left, the chosen branch's details in the middle. Choosing only changes what is shown.
const pickedId = ref<number | null>(
    props.selectedBranchId ?? props.branches[0]?.id ?? null,
);
const current = computed(
    () =>
        props.branches.find((branch) => branch.id === pickedId.value) ??
        props.branches[0] ??
        null,
);
const initial = (name: string) => name.trim().charAt(0).toUpperCase();
</script>

<template>
    <Head title="Branches" />
    <PageFrame>
        <header class="min-w-0 space-y-1">
            <h1
                class="text-[26px] font-semibold tracking-[-0.02em] text-foreground lg:text-[30px]"
            >
                Branches
            </h1>
            <p class="text-[13px] text-muted-foreground">
                Locations available within your current permission scope.
            </p>
        </header>
        <div
            class="grid items-start gap-4 lg:grid-cols-[280px_minmax(0,1fr)]"
            data-test="branches-workspace"
        >
            <aside
                class="flex min-w-0 flex-col gap-0.5 rounded-[14px] border bg-card p-3 shadow-card"
                aria-label="Branches"
            >
                <h2
                    class="px-2 pb-2.5 text-[17px] font-semibold tracking-[-0.01em]"
                >
                    Branches
                </h2>
                <button
                    v-for="branch in branches"
                    :key="branch.id"
                    type="button"
                    :aria-pressed="current?.id === branch.id"
                    class="flex min-h-11 w-full items-center gap-3 rounded-[12px] px-2 py-2 text-left transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-pressed:bg-muted"
                    @click="pickedId = branch.id"
                >
                    <span
                        class="flex size-9 flex-none items-center justify-center rounded-[10px] bg-muted text-[13px] font-semibold"
                        aria-hidden="true"
                        >{{ initial(branch.name) }}</span
                    >
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium">{{
                            branch.name
                        }}</span>
                        <span
                            class="block truncate text-[12.5px] text-muted-foreground"
                            >{{ branch.code }} · {{ branch.timezone }}</span
                        >
                    </span>
                    <StatusBadge
                        :status="branch.isActive ? 'active' : 'inactive'"
                        :tone="branch.isActive ? 'success' : 'danger'"
                        :label="branch.isActive ? 'Active' : 'Inactive'"
                    />
                </button>
            </aside>

            <main v-if="current" class="min-w-0">
                <section
                    class="flex flex-col gap-4 rounded-[14px] border bg-card p-4 shadow-card sm:p-5"
                    :aria-label="current.name"
                >
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h2
                            class="text-[22px] font-semibold tracking-[-0.02em]"
                        >
                            {{ current.name }}
                        </h2>
                        <StatusBadge
                            :status="current.isActive ? 'active' : 'inactive'"
                            :tone="current.isActive ? 'success' : 'danger'"
                            :label="current.isActive ? 'Active' : 'Inactive'"
                        />
                    </div>
                    <div
                        class="grid gap-2.5 sm:grid-cols-[repeat(auto-fit,minmax(180px,1fr))]"
                    >
                        <div class="min-w-0 rounded-[12px] bg-card-quiet p-3.5">
                            <span
                                class="block text-[12.5px] text-muted-foreground"
                                >Code</span
                            >
                            <span
                                class="font-medium [overflow-wrap:anywhere]"
                                >{{ current.code }}</span
                            >
                        </div>
                        <div class="min-w-0 rounded-[12px] bg-card-quiet p-3.5">
                            <span
                                class="flex items-center gap-1.5 text-[12.5px] text-muted-foreground"
                                ><Clock3 class="size-3.5" aria-hidden="true" />
                                Time zone</span
                            >
                            <span
                                class="font-medium [overflow-wrap:anywhere]"
                                >{{ current.timezone }}</span
                            >
                        </div>
                        <div class="min-w-0 rounded-[12px] bg-card-quiet p-3.5">
                            <span
                                class="flex items-center gap-1.5 text-[12.5px] text-muted-foreground"
                                ><MapPin class="size-3.5" aria-hidden="true" />
                                Location</span
                            >
                            <span class="font-medium"
                                >Klinik Putrijaya branch</span
                            >
                        </div>
                    </div>
                    <Link
                        :href="`/branches/${current.id}`"
                        class="inline-flex min-h-11 items-center self-start font-medium text-link hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:min-h-9"
                        >View authorised branch →</Link
                    >
                </section>
            </main>
        </div>
    </PageFrame>
</template>
