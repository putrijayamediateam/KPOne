<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    Archive,
    ArrowRight,
    Bot,
    Building2,
    ChartNoAxesCombined,
    ClipboardList,
    FileText,
    Globe,
    Ticket,
    Users,
    X,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, nextTick, onMounted, ref } from 'vue';
import { Input } from '@/components/ui/input';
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
 * Page review (owner pick C, 9 Dec 2026): the groups are a list on the left and one group's pages show at a time.
 * The chosen group is kept in the address (#inventory), so Back from a page returns to it; nothing is stored.
 */
const groupFromAddress = () => {
    const key =
        typeof window === 'undefined' ? '' : window.location.hash.slice(1);

    return (
        props.groups.find((group) => group.icon === key)?.title ??
        props.groups[0]?.title ??
        ''
    );
};
const chosen = ref(groupFromAddress());
// On a phone the groups are a sideways strip: bring the open one into view.
const groupNav = ref<HTMLElement | null>(null);
const showChosen = () =>
    groupNav.value
        ?.querySelector('[aria-current="true"]')
        ?.scrollIntoView({ block: 'nearest', inline: 'center' });
onMounted(showChosen);

/**
 * "Find a page": narrows the links the server already listed for this person (it never adds one, so a page their
 * permissions hide cannot appear). Every typed word must be in the page's title, its description or its card's title, so
 * "stock count" or "refund" finds it. While a search is typed it looks in every group. Nothing is sent or stored. Hidden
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
// Without a search only the chosen group shows; with one, every group that has a match.
const hasMatch = (group: (typeof props.groups)[number]) =>
    searching.value
        ? group.links.some((link) => matches(group, link))
        : group.title === chosen.value;
const choose = (group: (typeof props.groups)[number]) => {
    chosen.value = group.title;
    query.value = '';
    window.history.replaceState(window.history.state, '', `#${group.icon}`);
    void nextTick(showChosen);
};
// One polite status line for the search: "3 pages match", or the empty message. The container is always in the page and
// only its text changes, so a screen reader says it once; the input does not point at it, so it is not read twice.
const noMatch = computed(() => searching.value && matchCount.value === 0);
const resultLine = computed(() =>
    !searching.value || noMatch.value
        ? ''
        : `${matchCount.value} ${matchCount.value === 1 ? 'page matches' : 'pages match'} in every group`,
);
const input = ref<{ $el: HTMLInputElement } | null>(null);
const clear = () => {
    query.value = '';
    input.value?.$el.focus();
};
</script>

<template>
    <Head title="Clinic Management" />
    <PageFrame>
        <PageHeader title="Clinic Management" />
        <!-- Page review (owner pick C, 10 Dec 2026): the groups are one sliding pill bar above the pages (like the AI
             agents hub), and the page cards are soft with no outline. -->
        <div class="flex min-w-0 flex-col gap-4">
            <nav
                ref="groupNav"
                aria-label="Page groups"
                class="relative flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px] lg:flex-wrap lg:overflow-visible lg:rounded-[22px]"
                data-testid="hub-groups"
            >
                <SlidingPill />
                <button
                    v-for="group in groups"
                    :key="group.title"
                    type="button"
                    :aria-current="
                        !searching && group.title === chosen
                            ? 'true'
                            : undefined
                    "
                    :class="[
                        'relative inline-flex min-h-11 shrink-0 items-center gap-2 rounded-full px-3 text-[13.5px] whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9',
                        !searching && group.title === chosen
                            ? 'bg-card font-semibold text-foreground shadow-card'
                            : 'font-medium text-muted-foreground hover:text-foreground',
                    ]"
                    @click="choose(group)"
                >
                    {{ group.title }}
                    <span
                        class="min-w-6 rounded-full bg-primary px-1.5 text-center text-[12px] font-semibold text-primary-foreground tabular-nums"
                        >{{ group.links.length }}</span
                    >
                </button>
            </nav>

            <div class="flex min-w-0 flex-col gap-3">
                <div class="max-w-xl text-[13px]">
                    <label for="hub-find" class="mb-2 block font-medium"
                        >Find a page
                        <span class="font-normal text-muted-foreground"
                            >in every group, for example “refund” or “stock
                            count”</span
                        ></label
                    >
                    <div class="relative">
                        <Input
                            id="hub-find"
                            ref="input"
                            v-model="query"
                            type="search"
                            autocomplete="off"
                            class="bg-card pr-11 [&::-webkit-search-cancel-button]:hidden [&::-webkit-search-cancel-button]:appearance-none"
                            data-testid="hub-find"
                        />
                        <button
                            v-if="query"
                            type="button"
                            aria-label="Clear search"
                            class="absolute top-1/2 right-0 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring lg:size-9"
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
                            class="mb-3 flex items-center gap-2 text-[17px] font-semibold"
                        >
                            <component
                                :is="icons[group.icon]"
                                class="size-5 text-accent-blue"
                                aria-hidden="true"
                            />
                            {{ group.title }}
                        </h2>
                        <ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                            <li
                                v-for="link in group.links"
                                v-show="matches(group, link)"
                                :key="link.title"
                                class="min-w-0"
                            >
                                <Link
                                    :href="link.href"
                                    class="group flex h-full min-h-16 items-center gap-3 rounded-[14px] bg-muted/50 px-3.5 py-3 transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                >
                                    <span class="min-w-0 flex-1">
                                        <span
                                            class="block text-sm font-semibold"
                                            >{{ link.title }}</span
                                        >
                                        <span
                                            class="mt-0.5 block text-[12.5px] leading-4 text-muted-foreground"
                                            >{{ link.description }}</span
                                        >
                                    </span>
                                    <ArrowRight
                                        class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>
                </div>
            </div>
        </div>
    </PageFrame>
</template>
