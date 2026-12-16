<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    Archive,
    Bot,
    Building2,
    ChartNoAxesCombined,
    ChevronRight,
    ClipboardList,
    FileText,
    Globe,
    Search,
    Ticket,
    Users,
    X,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { hubLinkMatches, searchWords } from '@/lib/clinic-hub-search';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Clinic Management', href: '/clinic-management' },
        ],
    },
});
const props = defineProps<{
    groups: {
        title: string;
        icon: string;
        links: { title: string; description: string; href: string }[];
    }[];
}>();
const icons: Record<string, Component> = {
    clinic: Building2,
    inventory: Archive,
    patients: Users,
    queue: Ticket,
    reports: ChartNoAxesCombined,
    panel: ClipboardList,
    staff: Users,
    documents: FileText,
    website: Globe,
    agents: Bot,
};

/**
 * Page review (owner pick F, 16 Dec 2026, "the tabs are too many"): the server's groups sit under four tabs, the search
 * shares the tab row, and each page is one tidy row in two columns. A group the map does not know joins "Clinic day",
 * so a new group is never lost; a tab with no group this person may open is not shown. The chosen tab is kept in the
 * address (#stock), so Back from a page returns to it; an old group address (#inventory) opens that group's tab.
 * Nothing is stored.
 */
const SECTIONS: { key: string; title: string; icons: string[] }[] = [
    {
        key: 'clinic',
        title: 'Clinic day',
        icons: ['clinic', 'queue', 'patients', 'documents'],
    },
    {
        key: 'stock',
        title: 'Stock and money',
        icons: ['inventory', 'panel', 'reports'],
    },
    { key: 'people', title: 'Staff', icons: ['staff'] },
    { key: 'online', title: 'Website and AI', icons: ['website', 'agents'] },
];
const sectionOf = (icon: string) =>
    SECTIONS.find((section) => section.icons.includes(icon))?.key ?? 'clinic';
const sections = computed(() =>
    SECTIONS.map((section) => {
        const members = props.groups.filter(
            (group) => sectionOf(group.icon) === section.key,
        );

        return {
            ...section,
            groups: members,
            count: members.reduce((sum, group) => sum + group.links.length, 0),
        };
    }).filter((section) => section.groups.length > 0),
);
const sectionFromAddress = () => {
    const key =
        typeof window === 'undefined' ? '' : window.location.hash.slice(1);

    if (sections.value.some((section) => section.key === key)) {
        return key;
    }

    const group = props.groups.find((item) => item.icon === key);

    return group ? sectionOf(group.icon) : (sections.value[0]?.key ?? '');
};
const chosen = ref(sectionFromAddress());

/**
 * "Find a page": narrows the links the server already listed for this person (it never adds one, so a page their
 * permissions hide cannot appear). Every typed word must be in the page's title, its description or its card's title, so
 * "stock count" or "refund" finds it. While a search is typed it looks in every tab. Nothing is sent or stored. Hidden
 * cards and rows use v-show, so they leave the reading order too.
 */
const query = ref('');
const words = computed(() => searchWords(query.value));
const searching = computed(() => words.value.length > 0);
const matches = (
    group: { title: string },
    link: { title: string; description: string },
) => hubLinkMatches(words.value, group.title, link);
const matchCount = computed(() =>
    props.groups.reduce(
        (sum, group) =>
            sum + group.links.filter((link) => matches(group, link)).length,
        0,
    ),
);
// Without a search only the chosen tab's groups show; with one, every group that has a match.
const hasMatch = (group: (typeof props.groups)[number]) =>
    searching.value
        ? group.links.some((link) => matches(group, link))
        : sectionOf(group.icon) === chosen.value;
const choose = (key: string) => {
    chosen.value = key;
    query.value = '';
    window.history.replaceState(window.history.state, '', `#${key}`);
};
// One polite status line for the search: "3 pages match", or the empty message. The container is always in the page and
// only its text changes, so a screen reader says it once; the input does not point at it, so it is not read twice.
const noMatch = computed(() => searching.value && matchCount.value === 0);
const resultLine = computed(() =>
    !searching.value || noMatch.value
        ? ''
        : `${matchCount.value} ${matchCount.value === 1 ? 'page matches' : 'pages match'} in every group`,
);
const clear = () => {
    query.value = '';
    document.getElementById('hub-find')?.focus();
};
</script>

<template>
    <Head title="Clinic Management" />
    <PageFrame>
        <PageHeader title="Clinic Management" />
        <div class="flex min-w-0 flex-col gap-4">
            <!-- The four tabs and the search share one row. -->
            <div class="flex min-w-0 flex-wrap items-center gap-3">
                <nav
                    aria-label="Page groups"
                    class="relative flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
                    data-testid="hub-groups"
                >
                    <SlidingPill />
                    <button
                        v-for="section in sections"
                        :key="section.key"
                        type="button"
                        :aria-current="
                            !searching && section.key === chosen
                                ? 'true'
                                : undefined
                        "
                        :class="[
                            'relative inline-flex min-h-11 shrink-0 items-center gap-2 rounded-full px-4 text-[14px] whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10',
                            !searching && section.key === chosen
                                ? 'bg-card font-semibold text-foreground shadow-card'
                                : 'font-medium text-muted-foreground hover:text-foreground',
                        ]"
                        @click="choose(section.key)"
                    >
                        {{ section.title }}
                        <span
                            class="min-w-6 rounded-full bg-primary px-1.5 text-center text-[12px] font-semibold text-primary-foreground tabular-nums"
                            >{{ section.count }}</span
                        >
                    </button>
                </nav>
                <div class="relative ml-auto w-full sm:w-80 xl:w-96">
                    <label for="hub-find" class="sr-only">Find a page</label>
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        id="hub-find"
                        v-model="query"
                        type="search"
                        autocomplete="off"
                        placeholder="Find a page, like “refund”"
                        class="h-11 w-full rounded-full border border-input bg-card pr-11 pl-10 text-sm shadow-card outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40 lg:h-10 [&::-webkit-search-cancel-button]:hidden [&::-webkit-search-cancel-button]:appearance-none"
                        data-testid="hub-find"
                    />
                    <button
                        v-if="query"
                        type="button"
                        aria-label="Clear search"
                        class="absolute top-1/2 right-0 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full text-muted-foreground outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring lg:size-9"
                        data-testid="hub-clear"
                        @click="clear"
                    >
                        <X class="size-4" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <div role="status" class="text-[13px] text-muted-foreground">
                <template v-if="resultLine">{{ resultLine }}</template>
                <p
                    v-if="noMatch"
                    class="rounded-2xl bg-card p-6 text-center shadow-card"
                    data-testid="hub-empty"
                >
                    No page matches “{{ query.trim() }}”.
                </p>
            </div>
            <div
                class="flex min-w-0 flex-col gap-6 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                data-testid="clinic-management-cards"
                v-show="!noMatch"
            >
                <section
                    v-for="(group, index) in groups"
                    v-show="hasMatch(group)"
                    :key="group.title"
                    :aria-labelledby="`clinic-card-${index}`"
                    class="min-w-0"
                >
                    <h2
                        :id="`clinic-card-${index}`"
                        class="mb-2 flex items-center gap-2 text-[17px] font-semibold"
                    >
                        <component
                            :is="icons[group.icon]"
                            class="size-5 text-accent-blue"
                            aria-hidden="true"
                        />
                        {{ group.title }}
                    </h2>
                    <!-- One tidy row per page, in two columns; the description is shortened and shown whole on hover. -->
                    <ul class="grid gap-x-8 md:grid-cols-2">
                        <li
                            v-for="link in group.links"
                            v-show="matches(group, link)"
                            :key="link.title"
                            class="min-w-0 border-b border-border/60"
                        >
                            <Link
                                :href="link.href"
                                :title="link.description"
                                class="group flex min-h-11 items-center gap-3 rounded-lg px-1.5 py-2 transition-colors hover:bg-muted/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            >
                                <span
                                    class="w-56 shrink-0 truncate text-sm font-semibold max-sm:w-auto max-sm:flex-1"
                                    >{{ link.title }}</span
                                >
                                <span
                                    class="min-w-0 flex-1 truncate text-[12.5px] text-muted-foreground max-sm:hidden"
                                    >{{ link.description }}</span
                                >
                                <ChevronRight
                                    class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </PageFrame>
</template>
