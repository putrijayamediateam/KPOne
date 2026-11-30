<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    Building2,
    ChevronRight,
    ClipboardPlus,
    FileText,
    ShieldCheck,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import type { Component } from 'vue';
import { mainMenuGroups } from '@/lib/workspace-navigation';
import type { WorkspaceDestination } from '@/lib/workspace-navigation';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Clinic Management', href: '/dashboard' }],
    },
});

defineProps<{
    summary: {
        organisation: string;
        activeBranch: { id: number; code: string; name: string } | null;
    };
}>();

const page = usePage();
const moduleGroups = computed(() =>
    page.props.workspace ? mainMenuGroups(page.props.workspace.navigation) : [],
);

const icons: Record<WorkspaceDestination['icon'], Component> = {
    activity: Activity,
    building: Building2,
    clipboard: ClipboardPlus,
    file: FileText,
    shield: ShieldCheck,
    users: Users,
};
</script>

<template>
    <Head title="Clinic Management" />
    <main
        class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6 p-4 md:p-6 lg:p-8"
    >
        <header>
            <h1
                class="text-[26px] leading-tight font-semibold tracking-[-0.02em] text-foreground lg:text-[30px]"
            >
                Clinic Management
            </h1>
            <p class="mt-1 max-w-2xl text-[13px] text-muted-foreground">
                Open an authorized workspace for {{ summary.organisation
                }}<template v-if="summary.activeBranch">
                    · {{ summary.activeBranch.name }}</template
                >.
            </p>
        </header>

        <div class="grid gap-6">
            <section
                v-for="(group, groupIndex) in moduleGroups"
                :key="group.label"
                :aria-labelledby="`module-group-${groupIndex}`"
            >
                <h2
                    :id="`module-group-${groupIndex}`"
                    class="mb-3 text-[17px] font-semibold text-foreground"
                >
                    {{ group.label }}
                </h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Link
                        v-for="destination in group.destinations"
                        :key="destination.href"
                        :href="destination.href"
                        class="group relative flex min-h-24 cursor-pointer items-start gap-3 rounded-xl border border-border bg-card p-4 text-left shadow-card transition-[border-color,background-color,box-shadow,transform] hover:-translate-y-px hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground transition-colors group-hover:bg-info-wash group-hover:text-link"
                        >
                            <component
                                :is="icons[destination.icon]"
                                class="size-4.5"
                                aria-hidden="true"
                            />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span
                                class="block text-[15px] font-semibold text-foreground"
                            >
                                {{ destination.label }}
                            </span>
                            <span
                                class="mt-1 block text-[13px] leading-5 text-muted-foreground"
                            >
                                {{ destination.description }}
                            </span>
                        </span>
                        <ChevronRight
                            class="mt-1 size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                            aria-hidden="true"
                        />
                    </Link>
                </div>
            </section>
        </div>
    </main>
</template>
